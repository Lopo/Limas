<?php

namespace Limas\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Limas\Annotation\UploadedFileCollection;
use Limas\Annotation\VirtualField;
use Limas\Controller\Actions\PartActions;
use Limas\Exceptions\CategoryNotAssignedException;
use Limas\Exceptions\MinStockLevelOutOfRangeException;
use Limas\Exceptions\StorageLocationNotAssignedException;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;


#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
// PartService::isInternalPartNumberUnique does an equality lookup on every
// part create/edit; without this it full-scans the Part table each save
#[ORM\Index(name: 'idx_part_internalpartnumber', columns: ['internalPartNumber'], options: ['lengths' => [191]])]
#[ApiResource(
	operations: [
		new GetCollection(
			controller: PartActions::class . '::getPartsAction',
			name: 'PartsGet'
		),
		new GetCollection(
			uriTemplate: 'parts/getPartParameterNames',
			controller: PartActions::class . '::getParameterNamesAction',
			deserialize: false
		),
		new GetCollection(
			uriTemplate: 'parts/getPartParameterValues',
			controller: PartActions::class . '::getParameterValuesAction',
			deserialize: false
		),
		new Post(
			controller: PartActions::class . '::PartPostAction',
			normalizationContext: ['groups' => ['default', 'readonly', 'detail']],
			name: 'PartPost'
		),
		new Get(
			normalizationContext: ['groups' => ['default', 'readonly', 'detail']]
		),
		new Put(
			controller: PartActions::class . '::PartPutAction',
			normalizationContext: ['groups' => ['default', 'readonly', 'detail']],
			deserialize: false,
			name: 'PartPut'
		),
		new Delete,
		new Put(
			uriTemplate: 'parts/{id}/addStock',
			controller: PartActions::class . '::AddStockAction',
			deserialize: false,
			name: 'PartAddStock'
		),
		new Put(
			uriTemplate: 'parts/{id}/removeStock',
			controller: PartActions::class . '::RemoveStockAction',
			deserialize: false,
			name: 'PartRemoveStock'
		),
		new Put(
			uriTemplate: 'parts/{id}/setStock',
			controller: PartActions::class . '::SetStockAction',
			deserialize: false,
			name: 'PartSetStock'
		),
		new Post(
			uriTemplate: 'parts/bulkMove',
			controller: PartActions::class . '::BulkMoveAction',
			read: false,
			deserialize: false,
			name: 'PartsBulkMove'
		)
	],
	normalizationContext: ['groups' => ['default', 'readonly']],
	denormalizationContext: ['groups' => ['default', 'detail', 'stock']]
)]
class Part
	extends BaseEntity
{
	#[ORM\ManyToOne(targetEntity: PartCategory::class)]
	#[Assert\NotNull]
	#[Groups(['default'])]
	#[ApiProperty(readableLink: true, writableLink: true)]
	private ?PartCategory $category = null;
	#[ORM\Column(type: Types::STRING)]
	#[Assert\Length(max: 255)]
	#[Assert\NotBlank]
	#[Groups(['default'])]
	private string $name;
	#[ORM\Column(type: Types::TEXT, nullable: true)]
	#[Groups(['default'])]
	private ?string $description = null;
	#[ORM\ManyToOne(targetEntity: Footprint::class)]
	#[Groups(['default'])]
	#[ApiProperty(readableLink: true, writableLink: true)]
	private ?Footprint $footprint = null;
	#[ORM\ManyToOne(targetEntity: PartMeasurementUnit::class, inversedBy: 'parts')]
	#[Groups(['default'])]
	#[ApiProperty(readableLink: true, writableLink: true)]
	private ?PartMeasurementUnit $partUnit = null;
	#[ORM\ManyToOne(targetEntity: StorageLocation::class)]
	#[Groups(['default'])]
	#[ApiProperty(readableLink: true, writableLink: true)]
	private ?StorageLocation $storageLocation = null;
	/** @var Collection<PartManufacturer> */
	#[ORM\OneToMany(targetEntity: PartManufacturer::class, mappedBy: 'part', cascade: ['persist', 'remove'], orphanRemoval: true)]
	#[ApiProperty(readableLink: true, writableLink: true)]
	#[Groups(['detail'])]
	private Collection $manufacturers;
	/** @var Collection<PartDistributor> */
	#[ORM\OneToMany(targetEntity: PartDistributor::class, mappedBy: 'part', cascade: ['persist', 'remove'], orphanRemoval: true)]
	#[ApiProperty(readableLink: true, writableLink: true)]
	#[Groups(['detail'])]
	private Collection $distributors;
	/** @var Collection<PartAttachment> */
	#[ORM\OneToMany(targetEntity: PartAttachment::class, mappedBy: 'part', cascade: ['persist', 'remove'], orphanRemoval: true)]
	#[Groups(['detail'])]
	#[UploadedFileCollection]
	private Collection $attachments;
	#[ORM\Column(type: Types::TEXT)]
	#[Groups(['default'])]
	private string $comment = '';
	#[ORM\Column(type: Types::INTEGER)]
	#[Groups(['readonly'])]
	private int $stockLevel = 0;
	#[ORM\Column(type: Types::INTEGER)]
	#[Groups(['default'])]
	private int $minStockLevel = 0;
	#[ORM\Column(type: Types::DECIMAL, precision: 13, scale: 4, nullable: false)]
	#[Groups(['readonly'])]
	private string $averagePrice = '0';
	/** @var Collection<StockEntry> */
	#[ORM\OneToMany(targetEntity: StockEntry::class, mappedBy: 'part', cascade: ['persist', 'remove'])]
	#[Groups(['stock'])]
	#[ApiProperty(writableLink: true)]
	private Collection $stockLevels;
	/** @var Collection<PartParameter> */
	#[ORM\OneToMany(targetEntity: PartParameter::class, mappedBy: 'part', cascade: ['persist', 'remove'], orphanRemoval: true)]
	#[Groups(['detail'])]
	#[ApiProperty(readableLink: true, writableLink: true)]
	private Collection $parameters;
	/** @var Collection<MetaPartParameterCriteria> */
	#[ORM\OneToMany(targetEntity: MetaPartParameterCriteria::class, mappedBy: 'part', cascade: ['persist', 'remove'], orphanRemoval: true)]
	#[Groups(['detail'])]
	private Collection $metaPartParameterCriterias;
	#[ORM\Column(type: Types::STRING, nullable: true)]
	#[Assert\Length(max: 255)]
	#[Groups(['default'])]
	private ?string $status;
	#[ORM\Column(type: Types::BOOLEAN)]
	#[Groups(['default'])]
	private bool $needsReview = false;
	#[ORM\Column(type: Types::STRING, nullable: true)]
	#[Assert\Length(max: 255)]
	#[Groups(['default'])]
	private ?string $partCondition;
	#[ORM\Column(type: Types::STRING, nullable: true)]
	#[Assert\Length(max: 255)]
	#[Groups(['default'])]
	private ?string $productionRemarks;
	#[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
	#[Groups(['readonly'])]
	private ?\DateTimeInterface $createDate = null;
	/** @var Collection<ProjectPart> */
	#[ORM\OneToMany(targetEntity: ProjectPart::class, mappedBy: 'part')]
	private Collection $projectParts;
	#[ORM\Column(type: Types::STRING, nullable: true)]
	#[Assert\Length(max: 255)]
	#[Groups(['default'])]
	private ?string $internalPartNumber = null;
	#[ORM\Column(type: Types::BOOLEAN, nullable: false)]
	#[Groups(['readonly'])]
	private bool $removals = false;
	#[ORM\Column(type: Types::BOOLEAN, nullable: false)]
	#[Groups(['readonly'])]
	private bool $lowStock = false;
	#[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
	#[Groups(['default'])]
	private bool $metaPart = false;
	#[Groups(['default'])]
	private array $metaPartMatches = [];
	/**
	 * Transient flat map populated by getPartsAction when the request carries
	 * ?includeParameters[]=… — lets list-view custom columns render specific
	 * PartParameter values without having to detail-load each row. Keyed by
	 * parameter name; value is the pre-formatted display string.
	 *
	 * VirtualField makes ReflectionService surface this as an ExtJS model
	 * field so renderers can use `record.get('paramValues')`.
	 *
	 * @var array<string, string>
	 */
	// ExtJS field type 'auto' keeps the object as-is in record.data
	// (Types::JSON would emit literal "json" which Ext doesn't know)
	#[VirtualField(type: 'auto')]
	#[Groups(['readonly'])]
	private array $paramValues = [];
	/**
	 * Flat category path, surfaced as an ExtJS model field so the parts grid
	 * can group rows by category client-side. The grid's groupField needs a
	 * flat field — ExtJS `record.get()` can't resolve the nested
	 * `category.categoryPath`. The value itself is serialized via
	 * getCategoryPath() (derived from the owning category); this property only
	 * exists so ReflectionService emits the `categoryPath` model field.
	 */
	#[VirtualField(type: 'string')]
	private string $categoryPath = '';


	public function __construct()
	{
		$this->manufacturers = new ArrayCollection;
		$this->distributors = new ArrayCollection;
		$this->attachments = new ArrayCollection;
		$this->stockLevels = new ArrayCollection;
		$this->parameters = new ArrayCollection;
		$this->metaPartParameterCriterias = new ArrayCollection;
		$this->projectParts = new ArrayCollection;
		$this->setCreateDate(new \DateTime);
	}

	public function setCreateDate(?\DateTimeInterface $createDate): self
	{
		$this->createDate = $createDate;
		return $this;
	}

	public function getProductionRemarks(): ?string
	{
		return $this->productionRemarks;
	}

	public function setProductionRemarks(?string $productionRemarks): self
	{
		$this->productionRemarks = $productionRemarks;
		return $this;
	}

	public function getMetaPartMatches(): array
	{
		return $this->metaPartMatches;
	}

	public function setMetaPartMatches(array $metaPartMatches): self
	{
		$this->metaPartMatches = $metaPartMatches;
		return $this;
	}

	/**
	 * @return array<string, string>
	 */
	public function getParamValues(): array
	{
		return $this->paramValues;
	}

	/**
	 * @param array<string, string> $paramValues
	 */
	public function setParamValues(array $paramValues): self
	{
		$this->paramValues = $paramValues;
		return $this;
	}

	public function isLowStock(): bool
	{
		return $this->lowStock;
	}

	public function setLowStock(bool $lowStock): self
	{
		$this->lowStock = $lowStock;
		return $this;
	}

	public function hasRemovals(): mixed
	{
		return $this->removals;
	}

	public function getName(): ?string
	{
		return $this->name;
	}

	public function setName(string $name): self
	{
		$this->name = $name;
		return $this;
	}

	public function getInternalPartNumber(): ?string
	{
		return $this->internalPartNumber;
	}

	public function setInternalPartNumber(?string $internalPartNumber): self
	{
		$this->internalPartNumber = $internalPartNumber;
		return $this;
	}

	public function getDescription(): ?string
	{
		return $this->description;
	}

	public function setDescription(?string $description): self
	{
		$this->description = $description;
		return $this;
	}

	public function getPartUnit(): ?PartMeasurementUnit
	{
		return $this->partUnit;
	}

	public function setPartUnit(?PartMeasurementUnit $partUnit): self
	{
		$this->partUnit = $partUnit;
		return $this;
	}

	public function getNeedsReview(): ?bool
	{
		return $this->needsReview;
	}

	public function setNeedsReview(bool $needsReview): self
	{
		$this->needsReview = $needsReview;
		return $this;
	}

	public function getPartCondition(): ?string
	{
		return $this->partCondition;
	}

	public function setPartCondition(?string $partCondition): self
	{
		$this->partCondition = $partCondition;
		return $this;
	}

	#[ORM\PostLoad]
	public function refreshCategoryPath(): void
	{
		$this->categoryPath = $this->category?->getCategoryPath() ?? '';
	}

	#[Groups(['default'])]
	public function getCategoryPath(): string
	{
		// Prefer the value primed on load; fall back to deriving it live for
		// parts built in-memory (not yet loaded), so callers like the label
		// generator still get the right path
		return $this->categoryPath !== ''
			? $this->categoryPath
			: ($this->category?->getCategoryPath() ?? '');
	}

	public function getFootprint(): ?Footprint
	{
		return $this->footprint;
	}

	public function setFootprint(?Footprint $footprint): self
	{
		$this->footprint = $footprint;
		return $this;
	}

	public function getComment(): ?string
	{
		return $this->comment;
	}

	public function setComment(string $comment): self
	{
		$this->comment = $comment;
		return $this;
	}

	public function getDistributors(): Collection
	{
		return $this->distributors;
	}

	public function getAttachments(): Collection
	{
		return $this->attachments;
	}

	public function getManufacturers(): Collection
	{
		return $this->manufacturers;
	}

	public function getParameters(): Collection
	{
		return $this->parameters;
	}

	public function getMetaPartParameterCriterias(): Collection
	{
		return $this->metaPartParameterCriterias;
	}

	public function getCreateDate(): ?\DateTimeInterface
	{
		return $this->createDate;
	}

	public function getStatus(): ?string
	{
		return $this->status;
	}

	public function setStatus(?string $status): self
	{
		$this->status = $status;
		return $this;
	}

	#[ORM\PrePersist]
	public function onPrePersist(): void
	{
		$this->executeSaveListener();
	}

	public function executeSaveListener(): void
	{
		$this->checkCategoryConsistency();
		$this->checkStorageLocationConsistency();
	}

	private function checkCategoryConsistency(): void
	{
		if ($this->getCategory() === null) {
			throw new CategoryNotAssignedException;
		}
	}

	public function getCategory(): ?PartCategory
	{
		return $this->category;
	}

	public function setCategory(?PartCategory $category): self
	{
		$this->category = $category;
		return $this;
	}

	private function checkStorageLocationConsistency(): void
	{
		if ($this->getStorageLocation() === null && !$this->isMetaPart()) {
			throw new StorageLocationNotAssignedException;
		}
	}

	public function getStorageLocation(): ?StorageLocation
	{
		return $this->storageLocation;
	}

	public function setStorageLocation(?StorageLocation $storageLocation = null): self
	{
		$this->storageLocation = $storageLocation;
		return $this;
	}

	public function isMetaPart(): ?bool
	{
		return $this->metaPart;
	}

	public function setMetaPart(bool $metaPart): self
	{
		$this->metaPart = $metaPart;
		return $this;
	}

	public function setRemovals(bool $removals = false): self
	{
		$this->removals = $removals;
		return $this;
	}

	public function getAveragePrice(): string
	{
		return $this->averagePrice;
	}

	public function setAveragePrice(string $averagePrice): self
	{
		$this->averagePrice = $averagePrice;
		return $this;
	}

	#[ORM\PreUpdate]
	public function onPreUpdate(): void
	{
		$this->executeSaveListener();
	}

	public function addStockLevel(StockEntry $stockEntry): self
	{
		$stockEntry->setPart($this);
		$this->stockLevels->add($stockEntry);
		return $this;
	}

	public function removeStockLevel(StockEntry $stockEntry): self
	{
		$stockEntry->setPart(null);
		$this->stockLevels->removeElement($stockEntry);
		return $this;
	}

	public function addParameter(PartParameter $partParameter): self
	{
		$partParameter->setPart($this);
		$this->parameters->add($partParameter);
		return $this;
	}

	public function removeParameter(PartParameter $partParameter): self
	{
		$partParameter->setPart(null);
		$this->parameters->removeElement($partParameter);
		return $this;
	}

	public function addMetaPartParameterCriteria(MetaPartParameterCriteria $metaPartParameterCriteria): self
	{
		$metaPartParameterCriteria->setPart($this);
		$this->metaPartParameterCriterias->add($metaPartParameterCriteria);
		return $this;
	}

	public function removeMetaPartParameterCriteria(MetaPartParameterCriteria $metaPartParameterCriteria): self
	{
		$metaPartParameterCriteria->setPart(null);
		$this->metaPartParameterCriterias->removeElement($metaPartParameterCriteria);
		return $this;
	}

	public function addAttachment(PartAttachment $partAttachment): self
	{
		$partAttachment->setPart($this);
		$this->attachments->add($partAttachment);
		return $this;
	}

	public function removeAttachment(PartAttachment $partAttachment): self
	{
		$partAttachment->setPart(null);
		$this->attachments->removeElement($partAttachment);
		return $this;
	}

	public function addManufacturer(PartManufacturer $partManufacturer): self
	{
		$partManufacturer->setPart($this);
		$this->manufacturers->add($partManufacturer);
		return $this;
	}

	public function removeManufacturer(PartManufacturer $partManufacturer): self
	{
		$partManufacturer->setPart(null);
		$this->manufacturers->removeElement($partManufacturer);
		return $this;
	}

	public function addDistributor(PartDistributor $partDistributor): self
	{
		$partDistributor->setPart($this);
		$this->distributors->add($partDistributor);
		return $this;
	}

	public function removeDistributor(PartDistributor $partDistributor): self
	{
		$partDistributor->setPart(null);
		$this->distributors->removeElement($partDistributor);
		return $this;
	}

	public function getProjectParts(): Collection
	{
		return $this->projectParts;
	}

	#[Groups(['default'])]
	public function getProjectNames(): array
	{
		$projectNames = [];
		foreach ($this->projectParts as $projectPart) {
			if ($projectPart->getProject() instanceof Project) {
				$projectNames[] = $projectPart->getProject()->getName();
			}
		}

		return array_unique($projectNames);
	}

	public function recomputeStockLevels(): self
	{
		$currentStock = $avgPrice = 0;
		$totalPartStockPrice = $lastPosEntryQuant = $lastPosEntryPrice = $negativeStock = 0;

		foreach ($this->getStockLevels() as $stockLevel) {
			$currentStock += $stockLevel->getStockLevel();

			if ($currentStock <= 0) {
				$avgPrice = 0;
				$totalPartStockPrice = 0;
				$negativeStock = $currentStock;
			} else {
				if ($stockLevel->getStockLevel() > 0) {
					$lastPosEntryQuant = $stockLevel->getStockLevel();
					$lastPosEntryPrice = $stockLevel->getPrice();
					$totalPartStockPrice += $lastPosEntryPrice * ($lastPosEntryQuant + $negativeStock);
					$avgPrice = $totalPartStockPrice / $currentStock;
				} else {
					if ($currentStock < $lastPosEntryQuant) {
						$totalPartStockPrice = $currentStock * $lastPosEntryPrice;
						$avgPrice = $totalPartStockPrice / $currentStock;
					} else {
						$totalPartStockPrice += $stockLevel->getStockLevel() * $avgPrice;
						$avgPrice = $totalPartStockPrice / $currentStock;
					}
					$negativeStock = 0;
				}
			}
		}

		$this->setStockLevel($currentStock);
		$this->setAveragePrice((string)$avgPrice);
		$this->setLowStock($currentStock < $this->getMinStockLevel());

		return $this;
	}

	public function getStockLevels(): Collection
	{
		return $this->stockLevels;
	}

	public function getMinStockLevel(): int
	{
		return $this->minStockLevel;
	}

	public function setMinStockLevel(int $minStockLevel): self
	{
		if ($minStockLevel < 0) {
			throw new MinStockLevelOutOfRangeException;
		}

		$this->minStockLevel = $minStockLevel;
		$this->setLowStock($this->getStockLevel() < $this->getMinStockLevel());

		return $this;
	}

	public function getStockLevel(): ?int
	{
		return $this->stockLevel;
	}

	public function setStockLevel(int $stockLevel): self
	{
		$this->stockLevel = $stockLevel;
		return $this;
	}


	public function getRemovals(): ?bool
	{
		return $this->removals;
	}

	public function getLowStock(): ?bool
	{
		return $this->lowStock;
	}

	public function getMetaPart(): ?bool
	{
		return $this->metaPart;
	}
}
