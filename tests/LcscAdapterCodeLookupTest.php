<?php

namespace Limas\Tests;

use Limas\Service\Integration\InfoProvider\Adapter\LcscAdapter;
use Limas\Service\Integration\InfoProvider\LcscService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;


/**
 * jlcsearch only knows the JLCPCB assembly catalogue. A query shaped like
 * an LCSC code is therefore also looked up directly at LCSC, so a part the
 * keyword search has never heard of is still found by its code.
 */
class LcscAdapterCodeLookupTest
	extends TestCase
{
	/** @var string[] */
	private array $requested = [];


	/**
	 * @param array<int, array<string, mixed>> $components jlcsearch answer
	 * @param array<string, array<string, mixed>> $details wmsc answers by code
	 */
	private function adapter(array $components, array $details): LcscAdapter
	{
		$client = new MockHttpClient(function (string $method, string $url) use ($components, $details): MockResponse {
			$this->requested[] = $url;
			if (str_contains($url, 'jlcsearch')) {
				return new MockResponse(json_encode(['components' => $components]));
			}
			parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
			$detail = $details[$query['productCode'] ?? ''] ?? null;
			return new MockResponse(json_encode($detail === null
				? ['code' => 404, 'ok' => false, 'result' => null]
				: ['code' => 200, 'ok' => true, 'result' => $detail]));
		});
		return new LcscAdapter(new LcscService($client, new ArrayAdapter));
	}

	public function testCodeUnknownToTheKeywordSearchIsFoundDirectly(): void
	{
		$adapter = $this->adapter([], [
			'C377741' => ['productCode' => 'C377741', 'brandNameEn' => 'Samsung Electro-Mechanics', 'productModel' => 'CL03C220GA3GNNC', 'productDescEn' => '22pF C0G 25V 0201', 'encapStandard' => '0201', 'stockNumber' => 120]
		]);

		$results = $adapter->searchByMpn('c377741');

		self::assertCount(1, $results);
		self::assertSame('C377741', $results[0]->sourceSku);
		self::assertSame('Samsung Electro-Mechanics', $results[0]->manufacturerName);
		self::assertSame('CL03C220GA3GNNC', $results[0]->manufacturerPartNumber);
		self::assertSame('0201', $results[0]->packageName);
		self::assertTrue($results[0]->isExactMatch);
	}

	public function testUnknownCodeYieldsNothing(): void
	{
		self::assertSame([], $this->adapter([], [])->searchByMpn('C1'));
	}

	public function testCodeAlreadyReturnedByTheKeywordSearchIsNotDuplicated(): void
	{
		$adapter = $this->adapter(
			[['lcsc' => 377741, 'mfr' => 'CL03C220GA3GNNC', 'package' => '0201']],
			['C377741' => ['productCode' => 'C377741', 'brandNameEn' => 'Samsung Electro-Mechanics', 'productModel' => 'CL03C220GA3GNNC']]
		);

		self::assertCount(1, $adapter->searchByMpn('C377741'));
	}

	public function testOrdinaryPartNumberDoesNotTriggerTheCodeLookup(): void
	{
		$this->adapter([], [])->searchByMpn('CL03C220GA3GNNC');

		self::assertCount(1, $this->requested);
		self::assertStringContainsString('jlcsearch', $this->requested[0]);
	}
}
