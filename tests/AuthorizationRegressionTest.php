<?php

namespace Limas\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use Limas\Entity\BatchJob;
use Limas\Entity\BatchJobQueryField;
use Limas\Entity\BatchJobUpdateField;
use Limas\Entity\BulkImportJob;
use Limas\Entity\Part;
use Limas\Entity\StockEntry;
use Limas\Entity\SystemNotice;
use Limas\Entity\TipOfTheDayHistory;
use Limas\Entity\User;
use Limas\Entity\UserProvider;
use Limas\Service\UserService;
use Limas\Tests\DataFixtures\PartCategoryDataLoader;
use Limas\Tests\DataFixtures\PartDataLoader;
use Limas\Tests\DataFixtures\StorageLocationCategoryDataLoader;
use Limas\Tests\DataFixtures\StorageLocationDataLoader;
use Limas\Tests\DataFixtures\UserDataLoader;
use Nette\Utils\Json;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;


/**
 * Regression tests for the authorization fixes of v1.2.8
 * (GHSA-8883-2whw-gwhm, GHSA-42pg-rv2f-6j27). Each test plays a regular ROLE_USER
 * account ("bob") against the admin's data and also checks that the
 * legitimate use of the same feature keeps working.
 */
class AuthorizationRegressionTest
	extends WebTestCase
{
	private int $partId;
	private int $adminId;
	private int $bobId;
	private int $adminEntryId;
	private int $adminHistoryId;
	private int $bobHistoryId;
	private int $noticeId;
	private int $builtinProviderId;
	private int $adminJobId;


	protected function setUp(): void
	{
		parent::setUp();
		$fixtures = self::getContainer()->get(DatabaseToolCollection::class)->get()->loadFixtures([
			UserDataLoader::class,
			StorageLocationCategoryDataLoader::class,
			StorageLocationDataLoader::class,
			PartCategoryDataLoader::class,
			PartDataLoader::class
		])->getReferenceRepository();

		$em = self::getContainer()->get(EntityManagerInterface::class);
		$provider = self::getContainer()->get(UserService::class)->getBuiltinProvider();
		$admin = $em->find(User::class, $fixtures->getReference('user.admin', User::class)->getId());
		$part = $em->find(Part::class, $fixtures->getReference('part.1', Part::class)->getId());

		$bob = (new User('bob', $provider))->setPassword('bob')->setRoles(['ROLE_USER']);
		$em->persist($bob);
		$entry = (new StockEntry)->setPart($part)->setUser($admin)->setStockLevel(100)->setComment('admin booked 100');
		$em->persist($entry);
		$adminHistory = (new TipOfTheDayHistory)->setUser($admin)->setName('admin-tip');
		$bobHistory = (new TipOfTheDayHistory)->setUser($bob)->setName('bob-tip');
		$em->persist($adminHistory);
		$em->persist($bobHistory);
		$notice = (new SystemNotice)->setDate(new \DateTime)->setTitle('Backup failed')->setDescription('real failure')->setType('LIMAS_BACKUP_FAIL_X');
		$em->persist($notice);
		$job = (new BulkImportJob)->setCreatedBy($admin)->setDefaultCategory($part->getCategory())->setDefaultStorage($part->getStorageLocation());
		$em->persist($job);
		$em->flush();

		$this->partId = $part->getId();
		$this->adminId = $admin->getId();
		$this->bobId = $bob->getId();
		$this->adminEntryId = $entry->getId();
		$this->adminHistoryId = $adminHistory->getId();
		$this->bobHistoryId = $bobHistory->getId();
		$this->noticeId = $notice->getId();
		$this->builtinProviderId = $provider->getId();
		$this->adminJobId = $job->getId();
	}

	private function bob(): KernelBrowser
	{
		return $this->makeClientWithCredentials('bob', 'bob');
	}

	private function em(): EntityManagerInterface
	{
		$em = self::getContainer()->get(EntityManagerInterface::class);
		$em->clear();
		return $em;
	}

	private function json(KernelBrowser $c, string $method, string $url, mixed $body = null, string $contentType = 'application/json'): int
	{
		$c->request($method, $url, [], [], ['CONTENT_TYPE' => $contentType], $body === null ? null : Json::encode($body));
		return $c->getResponse()->getStatusCode();
	}

	private function filterStatus(KernelBrowser $c, string $resource, array $filter): int
	{
		$c->request('GET', $resource . '?filter=' . rawurlencode(Json::encode($filter)));
		return $c->getResponse()->getStatusCode();
	}

	// --- BatchJob ---------------------------------------------------------

	public function testBatchJobCannotTargetUsers(): void
	{
		$c = $this->bob();
		self::assertSame(422, $this->json($c, 'POST', '/api/batch_jobs', [
			'name' => 'pwn',
			'baseEntity' => 'Limas.Entity.User',
			'batchJobQueryFields' => [['property' => 'username', 'operator' => '=', 'value' => 'admin', 'description' => '', 'dynamic' => false]],
			'batchJobUpdateFields' => [['property' => 'email', 'value' => 'pwned@test', 'description' => '', 'dynamic' => false]]
		]));

		// A job stored before the fix (bypassing validation) must not run either
		$em = $this->em();
		$job = (new BatchJob)->setName('legacy')->setBaseEntity('Limas.Entity.User');
		$job->addBatchJobQueryField((new BatchJobQueryField)->setProperty('username')->setOperator('=')->setValue('admin')->setDescription('')->setDynamic(false));
		$job->addBatchJobUpdateField((new BatchJobUpdateField)->setProperty('email')->setValue('pwned@test')->setDescription('')->setDynamic(false));
		$em->persist($job);
		$em->flush();
		self::assertSame(400, $this->json($c, 'PUT', '/api/batch_jobs/' . $job->getId() . '/execute', new \stdClass));
		self::assertSame('foo@bar.com', $this->em()->find(User::class, $this->adminId)->getEmail());
	}

	public function testBatchJobRejectsServerManagedFieldsAndBadReferences(): void
	{
		$c = $this->bob();
		foreach ([
			         ['property' => 'stockLevel', 'value' => '999'], // readonly group
			         ['property' => 'parameters', 'value' => 'x'], // collection
			         ['property' => 'storageLocation', 'value' => '/api/users/' . $this->adminId] // wrong target class
		         ] as $update) {
			$em = $this->em();
			$job = (new BatchJob)->setName('bad-' . $update['property'])->setBaseEntity('Limas.Entity.Part');
			$job->addBatchJobQueryField((new BatchJobQueryField)->setProperty('id')->setOperator('=')->setValue((string)$this->partId)->setDescription('')->setDynamic(false));
			$job->addBatchJobUpdateField((new BatchJobUpdateField)->setProperty($update['property'])->setValue($update['value'])->setDescription('')->setDynamic(false));
			$em->persist($job);
			$em->flush();
			self::assertSame(400, $this->json($c, 'PUT', '/api/batch_jobs/' . $job->getId() . '/execute', new \stdClass), $update['property']);
		}
		self::assertNotSame(999, $this->em()->find(Part::class, $this->partId)->getStockLevel(), 'stockLevel unchanged');
	}

	public function testBatchJobStillUpdatesParts(): void
	{
		$c = $this->bob();
		self::assertSame(201, $this->json($c, 'POST', '/api/batch_jobs', [
			'name' => 'rename',
			'baseEntity' => 'Limas.Entity.Part',
			'batchJobQueryFields' => [['property' => 'id', 'operator' => '=', 'value' => (string)$this->partId, 'description' => '', 'dynamic' => false]],
			'batchJobUpdateFields' => [['property' => 'comment', 'value' => 'batch edited', 'description' => '', 'dynamic' => false]]
		]));
		preg_match('#/(\d+)$#', Json::decode((string)$c->getResponse()->getContent(), true)['@id'], $m);
		self::assertSame(200, $this->json($c, 'PUT', '/api/batch_jobs/' . $m[1] . '/execute', new \stdClass));
		self::assertSame('batch edited', $this->em()->find(Part::class, $this->partId)->getComment());
	}

	// --- AdvancedSearchFilter -------------------------------------------

	public function testFilterCannotReachSensitiveUserFields(): void
	{
		$c = $this->bob();
		foreach (['user.password', 'user.email', 'user.passwordChangedAt', 'user.roles'] as $property) {
			self::assertSame(400, $this->filterStatus($c, '/api/stock_entries', [['property' => $property, 'operator' => 'like', 'value' => 'a%']]), $property);
			$c->request('GET', '/api/stock_entries?order=' . rawurlencode(Json::encode([['property' => $property, 'direction' => 'ASC']])));
			self::assertSame(400, $c->getResponse()->getStatusCode(), 'order by ' . $property);
		}
		// Ordinary filtering, including on the embedded user's name, still works
		self::assertSame(200, $this->filterStatus($c, '/api/stock_entries', [['property' => 'user.username', 'operator' => '=', 'value' => 'admin']]));
		self::assertSame(200, $this->filterStatus($c, '/api/parts', [['property' => 'name', 'operator' => 'like', 'value' => '%FOO%']]));
	}

	public function testMalformedFilterIsBadRequestAndQuotesAreSearchable(): void
	{
		$c = $this->bob();
		self::assertSame(400, $this->filterStatus($c, '/api/parts', [['property' => 'name', 'operator' => 'sleep', 'value' => 'x']]));
		$c->request('GET', '/api/parts?filter=' . rawurlencode('[{bad'));
		self::assertSame(400, $c->getResponse()->getStatusCode());
		// Search text with quotes/backslashes used to be rejected as an "Invalid URI"
		self::assertSame(200, $this->filterStatus($c, '/api/parts', [['property' => 'name', 'operator' => 'like', 'value' => "%a\\'b\"c%"]]));
		// IRIs in filter values are still resolved
		self::assertSame(200, $this->filterStatus($c, '/api/stock_entries', [['property' => 'part', 'operator' => '=', 'value' => '/api/parts/' . $this->partId]]));
		self::assertSame(1, Json::decode((string)$c->getResponse()->getContent(), true)['hydra:totalItems']);
	}

	// --- Nested writes into User / StockEntry ----------------------------

	public function testNestedUserWriteThroughTipHistoryIsRejected(): void
	{
		$c = $this->bob();
		foreach (['application/ld+json', 'application/json'] as $ct) {
			$status = $this->json($c, 'PUT', '/api/tip_of_the_day_histories/' . $this->bobHistoryId, [
				'name' => 'bob-tip',
				'user' => ['@id' => '/api/users/' . $this->adminId, 'username' => 'renamed-by-bob']
			], $ct);
			self::assertGreaterThanOrEqual(400, $status, $ct);
			self::assertSame('admin', $this->em()->find(User::class, $this->adminId)->getUsername(), $ct);
		}
	}

	public function testTipHistoryItemsAreOwnerScoped(): void
	{
		$c = $this->bob();
		$c->request('GET', '/api/tip_of_the_day_histories/' . $this->adminHistoryId);
		self::assertSame(403, $c->getResponse()->getStatusCode());
		$c->request('DELETE', '/api/tip_of_the_day_histories/' . $this->adminHistoryId);
		self::assertSame(403, $c->getResponse()->getStatusCode());
		self::assertNotNull($this->em()->find(TipOfTheDayHistory::class, $this->adminHistoryId));

		$c->request('GET', '/api/tip_of_the_day_histories/' . $this->bobHistoryId);
		self::assertSame(200, $c->getResponse()->getStatusCode());
		$c->request('GET', '/api/tip_of_the_day_histories');
		self::assertSame(200, $c->getResponse()->getStatusCode());
	}

	public function testPartCreateCannotHijackExistingStockEntry(): void
	{
		$c = $this->bob();
		$part = $this->em()->find(Part::class, $this->partId);
		self::assertSame(400, $this->json($c, 'POST', '/api/parts', [
			'name' => 'hijack',
			'category' => '/api/part_categories/' . $part->getCategory()->getId(),
			'storageLocation' => '/api/storage_locations/' . $part->getStorageLocation()->getId(),
			'stockLevels' => [['@id' => '/api/stock_entries/' . $this->adminEntryId, 'stockLevel' => -500, 'comment' => 'hijacked']]
		]));
		$entry = $this->em()->find(StockEntry::class, $this->adminEntryId);
		self::assertSame(100, $entry->getStockLevel());
		self::assertSame('admin booked 100', $entry->getComment());
		self::assertSame($this->partId, $entry->getPart()->getId());
		self::assertSame($this->adminId, $entry->getUser()->getId());
	}

	public function testPartCreateIgnoresServerManagedFields(): void
	{
		$c = $this->bob();
		$part = $this->em()->find(Part::class, $this->partId);
		self::assertSame(201, $this->json($c, 'POST', '/api/parts', [
			'name' => 'computed fields',
			'category' => '/api/part_categories/' . $part->getCategory()->getId(),
			'storageLocation' => '/api/storage_locations/' . $part->getStorageLocation()->getId(),
			'stockLevel' => 12345,
			'averagePrice' => '999'
		]));
		preg_match('#/api/parts/(\d+)#', Json::decode((string)$c->getResponse()->getContent(), true)['@id'], $m);
		$created = $this->em()->find(Part::class, (int)$m[1]);
		self::assertSame(0, $created->getStockLevel());
	}

	// --- Admin-only configuration ----------------------------------------

	public function testUserProvidersAreAdminOnlyToChange(): void
	{
		$c = $this->bob();
		self::assertSame(200, $this->json($c, 'GET', '/api/user_providers'));
		self::assertSame(403, $this->json($c, 'POST', '/api/user_providers', ['type' => 'probe', 'editable' => true]));
		self::assertSame(403, $this->json($c, 'PUT', '/api/user_providers/' . $this->builtinProviderId, ['type' => 'LDAP']));
		self::assertSame(403, $this->json($c, 'DELETE', '/api/user_providers/' . $this->builtinProviderId));
		self::assertSame('Builtin', $this->em()->find(UserProvider::class, $this->builtinProviderId)->getType());
	}

	public function testSystemNoticesAreAdminOnlyToCreateAndAcknowledge(): void
	{
		$c = $this->bob();
		self::assertSame(200, $this->json($c, 'GET', '/api/system_notices'));
		self::assertSame(403, $this->json($c, 'POST', '/api/system_notices', [
			'date' => '2026-11-05T00:00:00+00:00', 'title' => 'fake', 'description' => 'fake', 'type' => 'LIMAS_BACKUP_FAIL_20991231', 'acknowledged' => true
		]));
		self::assertSame(403, $this->json($c, 'PUT', '/api/system_notices/' . $this->noticeId . '/acknowledge', new \stdClass));
		self::assertFalse((bool)$this->em()->find(SystemNotice::class, $this->noticeId)->isAcknowledged());

		$admin = $this->makeAuthenticatedClient();
		self::assertSame(200, $this->json($admin, 'PUT', '/api/system_notices/' . $this->noticeId . '/acknowledge', new \stdClass));
		self::assertTrue((bool)$this->em()->find(SystemNotice::class, $this->noticeId)->isAcknowledged());
	}

	// --- Login response / user editing ------------------------------------

	public function testLoginResponseOmitsCredentials(): void
	{
		$c = $this->bob();
		$c->request('POST', '/api/users/login');
		self::assertSame(200, $c->getResponse()->getStatusCode());
		$keys = array_keys(Json::decode((string)$c->getResponse()->getContent(), true));
		foreach (['password', 'passwordChangedAt', 'lastSeen', 'newPassword'] as $secret) {
			self::assertNotContains($secret, $keys, $secret);
		}
		foreach (['username', 'roles', 'initialUserPreferences'] as $needed) {
			self::assertContains($needed, $keys, $needed);
		}
	}

	public function testAdminEditWithoutPasswordKeepsPassword(): void
	{
		$admin = $this->makeAuthenticatedClient();
		self::assertSame(200, $this->json($admin, 'PUT', '/api/users/' . $this->bobId, [
			'username' => 'bob', 'email' => 'bob@test.example', 'newPassword' => '', 'active' => true,
			'roles' => ['ROLE_ADMIN']
		]));
		$bob = $this->em()->find(User::class, $this->bobId);
		self::assertSame('bob@test.example', $bob->getEmail());
		self::assertNotContains('ROLE_ADMIN', $bob->getRoles(), 'roles are not writable through the API');

		$c = $this->bob();
		$c->request('POST', '/api/users/login');
		self::assertSame(200, $c->getResponse()->getStatusCode(), 'bob can still log in with his old password');
	}

	// --- System info / bulk import ---------------------------------------

	public function testSystemInformationIsRedactedForRegularUsers(): void
	{
		$names = fn(KernelBrowser $c): array => array_column(Json::decode((string)$c->getResponse()->getContent(), true), 'name');

		$c = $this->bob();
		$c->request('GET', '/api/system_information');
		self::assertSame(200, $c->getResponse()->getStatusCode());
		self::assertNotContains('Data Directory', $names($c));
		self::assertContains('PHP Version', $names($c));
		$c->request('GET', '/api/system_status');
		$status = Json::decode((string)$c->getResponse()->getContent(), true);
		self::assertArrayHasKey('schemaStatus', $status);
		self::assertArrayNotHasKey('schemaQueries', $status);

		$admin = $this->makeAuthenticatedClient();
		$admin->request('GET', '/api/system_information');
		self::assertContains('Data Directory', $names($admin));
	}

	public function testBulkImportJobIsOwnerScoped(): void
	{
		$c = $this->bob();
		$c->request('GET', '/api/bulk-import-jobs/' . $this->adminJobId);
		self::assertSame(404, $c->getResponse()->getStatusCode());

		$admin = $this->makeAuthenticatedClient();
		$admin->request('GET', '/api/bulk-import-jobs/' . $this->adminJobId);
		self::assertSame(200, $admin->getResponse()->getStatusCode());
	}
}
