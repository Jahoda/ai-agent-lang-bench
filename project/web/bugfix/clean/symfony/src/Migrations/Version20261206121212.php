<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206121212 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the ledger schema';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE account (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                name VARCHAR(32) NOT NULL,
                currency VARCHAR(3) NOT NULL,
                user_id INTEGER NOT NULL,
                CONSTRAINT FK_7D3656A4A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_7D3656A4A76ED3955E237E06 ON account (user_id, name)');
        $this->addSql('CREATE INDEX IDX_7D3656A4A76ED395 ON account (user_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE api_token (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                token_hash VARCHAR(64) NOT NULL,
                user_id INTEGER NOT NULL,
                CONSTRAINT FK_7BA2F5EBA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_7BA2F5EBB3BC57DA ON api_token (token_hash)');
        $this->addSql('CREATE INDEX IDX_7BA2F5EBA76ED395 ON api_token (user_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE app_user (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                email VARCHAR(254) NOT NULL,
                password_hash VARCHAR(255) NOT NULL
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9E7927C74 ON app_user (email)');
        $this->addSql(<<<'SQL'
            CREATE TABLE exchange_rate (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                currency VARCHAR(3) NOT NULL,
                micros BIGINT NOT NULL,
                user_id INTEGER NOT NULL,
                CONSTRAINT FK_E9521FABA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_E9521FABA76ED3956956883F ON exchange_rate (user_id, currency)');
        $this->addSql('CREATE INDEX IDX_E9521FABA76ED395 ON exchange_rate (user_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE ledger_transaction (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                linked_id INTEGER DEFAULT NULL,
                date DATE NOT NULL,
                amount_cents BIGINT NOT NULL,
                category VARCHAR(32) NOT NULL,
                note VARCHAR(200) NOT NULL,
                account_id INTEGER NOT NULL,
                CONSTRAINT FK_AAA417A79B6B5FBA FOREIGN KEY (account_id) REFERENCES account (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_AAA417A79B6B5FBAAA9E377A ON ledger_transaction (account_id, date)');
        $this->addSql('CREATE INDEX IDX_AAA417A79B6B5FBA ON ledger_transaction (account_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE account');
        $this->addSql('DROP TABLE api_token');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE exchange_rate');
        $this->addSql('DROP TABLE ledger_transaction');
    }
}
