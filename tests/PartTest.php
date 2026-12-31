<?php

namespace Limas\Tests;

use Doctrine\Common\DataFixtures\ReferenceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use Limas\Entity\Distributor;
use Limas\Entity\Manufacturer;
use Limas\Entity\Part;
use Limas\Entity\PartAttachment;
use Limas\Entity\PartCategory;
use Limas\Entity\PartDistributor;
use Limas\Entity\PartManufacturer;
use Limas\Entity\StorageLocation;
use Limas\Exceptions\CategoryNotAssignedException;
use Limas\Exceptions\StorageLocationNotAssignedException;
use Limas\Service\UploadedFileService;
use Limas\Tests\DataFixtures\DistributorDataLoader;
use Limas\Tests\DataFixtures\ManufacturerDataLoader;
use Limas\Tests\DataFixtures\PartCategoryDataLoader;
use Limas\Tests\DataFixtures\PartDataLoader;
use Limas\Tests\DataFixtures\StorageLocationCategoryDataLoader;
use Limas\Tests\DataFixtures\StorageLocationDataLoader;
use Limas\Tests\DataFixtures\UserDataLoader;
use Nette\Utils\Json;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;


class PartTest
	extends WebTestCase
{
	protected ReferenceRepository $fixtures;
	protected KernelBrowser $testClient;


	protected function setUp(): void
	{
		parent::setUp();
		$this->fixtures = self::getContainer()->get(DatabaseToolCollection::class)->get()->loadFixtures([
			UserDataLoader::class,
			StorageLocationCategoryDataLoader::class,
			StorageLocationDataLoader::class,
			PartCategoryDataLoader::class,
			PartDataLoader::class,
			ManufacturerDataLoader::class,
			DistributorDataLoader::class
		])->getReferenceRepository();
	}

	public function testCategoryRequired(): void
	{
		$this->expectException(CategoryNotAssignedException::class);
		$container = self::getContainer();
		$part = (new Part)
			->setName('TEST')
			->setStorageLocation($this->fixtures->getReference('storagelocation.first', StorageLocation::class));
		$container->get(EntityManagerInterface::class)->persist($part);
		$container->get(EntityManagerInterface::class)->flush($part);
	}

	public function testStorageLocationRequired(): void
	{
		$this->expectException(StorageLocationNotAssignedException::class);
		$container = self::getContainer();
		$part = (new Part)
			->setName('TEST')
			->setCategory($this->fixtures->getReference('partcategory.root', PartCategory::class));

		$container->get(EntityManagerInterface::class)->persist($part);
		$container->get(EntityManagerInterface::class)->flush($part);
	}
/*
	public function testBasics(): void
	{
		$container = self::getContainer();
		$part = (new Part)
			->setName('TEST')
			->setCategory($this->fixtures->getReference('partcategory.root', PartCategory::class))
			->setStorageLocation($this->fixtures->getReference('storagelocation.first', StorageLocation::class));

		$container->get(EntityManagerInterface::class)->persist($part);
		$container->get(EntityManagerInterface::class)->flush($part);
	}*/

	public function testAssociationRemoval(): void
	{
		$container = self::getContainer();
		$part = (new Part)
			->setName('TEST')
			->setCategory($this->fixtures->getReference('partcategory.root', PartCategory::class))
			->setStorageLocation($this->fixtures->getReference('storagelocation.first', StorageLocation::class));

		$partManufacturer = (new PartManufacturer)
			->setManufacturer($this->fixtures->getReference('manufacturer.first', Manufacturer::class));
		$part->addManufacturer($partManufacturer);

		$partDistributor = (new PartDistributor)
			->setDistributor($this->fixtures->getReference('distributor.first', Distributor::class));
		$part->addDistributor($partDistributor);

		$partAttachment = new PartAttachment;

		$fileService = $container->get(UploadedFileService::class);
		$fileService->replaceFromData($partAttachment, 'BLA', 'test.txt');

		$part->addAttachment($partAttachment);

		$em = $container->get(EntityManagerInterface::class);
		$em->persist($part);
		$em->flush();

		$part->removeDistributor($partDistributor);
		$part->removeManufacturer($partManufacturer);
		$part->removeAttachment($partAttachment);

		$em->flush();

		$storage = $fileService->getStorage($partAttachment);

		self::assertNull($partDistributor->getId());
		self::assertNull($partManufacturer->getId());
		self::assertNull($partAttachment->getId());
		self::assertFalse($storage->has($partAttachment->getFilename()));
	}

	private function postPart(array $fields): KernelBrowser
	{
		$client = $this->makeAuthenticatedClient();
		$client->request('POST', '/api/parts', [], [], ['CONTENT_TYPE' => 'application/json'], Json::encode($fields + [
				'category' => '/api/part_categories/' . $this->fixtures->getReference('partcategory.first', PartCategory::class)->getId(),
				'storageLocation' => '/api/storage_locations/' . $this->fixtures->getReference('storagelocation.first', StorageLocation::class)->getId()
			]));
		return $client;
	}

	/**
	 * Distributor descriptions routinely exceed 255 characters; the column is a TEXT one
	 */
	public function testLongDescriptionIsStored(): void
	{
		$description = str_repeat('R:1.7V~2.3V、G:2.5V~3.5V ', 20);
		self::assertGreaterThan(255, mb_strlen($description));

		$client = $this->postPart(['name' => 'LONG-DESCRIPTION', 'description' => $description]);

		self::assertSame(201, $client->getResponse()->getStatusCode());
		$part = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Part::class)->findOneBy(['name' => 'LONG-DESCRIPTION']);
		self::assertSame($description, $part->getDescription());
	}

	/**
	 * The remaining string columns are limited to 255 characters: a longer value is a validation error, not a failed INSERT
	 */
	public function testOverlongNameIsRejected(): void
	{
		$client = $this->postPart(['name' => str_repeat('N', 256)]);

		self::assertSame(422, $client->getResponse()->getStatusCode());
	}
}
