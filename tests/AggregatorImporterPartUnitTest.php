<?php

namespace Limas\Tests;

use Doctrine\Common\DataFixtures\ReferenceRepository;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use Limas\Entity\PartCategory;
use Limas\Entity\PartMeasurementUnit;
use Limas\Entity\StorageLocation;
use Limas\Service\Integration\InfoProvider\AggregatorImporter;
use Limas\Service\Integration\InfoProvider\Dto\AggregatedPartCandidate;
use Limas\Service\Integration\InfoProvider\Dto\FieldWithProvenance;
use Limas\Tests\DataFixtures\PartCategoryDataLoader;
use Limas\Tests\DataFixtures\PartDataLoader;
use Limas\Tests\DataFixtures\StorageLocationCategoryDataLoader;
use Limas\Tests\DataFixtures\StorageLocationDataLoader;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;


/**
 * A part created by the backend import path gets the default measurement
 * unit, like one created through the part editor
 */
class AggregatorImporterPartUnitTest
	extends KernelTestCase
{
	private ReferenceRepository $fixtures;


	protected function setUp(): void
	{
		parent::setUp();
		$this->fixtures = self::getContainer()->get(DatabaseToolCollection::class)->get()->loadFixtures([
			StorageLocationCategoryDataLoader::class,
			StorageLocationDataLoader::class,
			PartCategoryDataLoader::class,
			PartDataLoader::class
		])->getReferenceRepository();
	}

	private function field(?string $value): FieldWithProvenance
	{
		return new FieldWithProvenance($value, [], false, FieldWithProvenance::RESOLUTION_ONLY_SOURCE);
	}

	public function testImportedPartGetsTheDefaultUnit(): void
	{
		$candidate = new AggregatedPartCandidate(
			$this->field('Limas Test Manufacturer'),
			$this->field('LTM-0001'),
			$this->field('Imported part'),
			$this->field(null),
			$this->field(null),
			$this->field(null),
			[],
			[],
			[],
			[]
		);

		$part = self::getContainer()->get(AggregatorImporter::class)->import(
			$candidate,
			$this->fixtures->getReference('partcategory.first', PartCategory::class),
			$this->fixtures->getReference('storagelocation.first', StorageLocation::class)
		);

		$default = $this->fixtures->getReference('partunit.default', PartMeasurementUnit::class);
		self::assertNotNull($part->getPartUnit());
		self::assertSame($default->getId(), $part->getPartUnit()->getId());
	}
}
