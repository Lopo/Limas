<?php declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;


final class Version20261231102848
	extends AbstractMigration
{
	public function up(Schema $schema): void
	{
		// Distributor descriptions routinely exceed 255 characters
		$this->addSql('ALTER TABLE Part CHANGE description description LONGTEXT DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('UPDATE Part SET description = LEFT(description, 255) WHERE CHAR_LENGTH(description) > 255');
		$this->addSql('ALTER TABLE Part CHANGE description description VARCHAR(255) DEFAULT NULL');
	}

	public function isTransactional(): bool
	{
		return false;
	}
}
