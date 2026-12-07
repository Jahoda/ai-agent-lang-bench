<?php declare(strict_types=1);

namespace App\Console;

use Nette\Database\Explorer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;


#[AsCommand(name: 'db:init', description: 'Creates the database schema if it does not exist yet')]
final class InitSchemaCommand extends Command
{
	private const array Schema = [
		'CREATE TABLE IF NOT EXISTS user (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			email TEXT NOT NULL UNIQUE,
			password TEXT NOT NULL
		)',
		'CREATE TABLE IF NOT EXISTS token (
			hash TEXT PRIMARY KEY,
			user_id INTEGER NOT NULL REFERENCES user(id)
		)',
		'CREATE TABLE IF NOT EXISTS rate (
			user_id INTEGER NOT NULL REFERENCES user(id),
			currency TEXT NOT NULL,
			rate INTEGER NOT NULL,
			PRIMARY KEY (user_id, currency)
		)',
		'CREATE TABLE IF NOT EXISTS account (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			user_id INTEGER NOT NULL REFERENCES user(id),
			name TEXT NOT NULL,
			currency TEXT NOT NULL,
			UNIQUE (user_id, name)
		)',
		'CREATE TABLE IF NOT EXISTS entry (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			account_id INTEGER NOT NULL REFERENCES account(id),
			date TEXT NOT NULL,
			amount INTEGER NOT NULL,
			category TEXT NOT NULL,
			note TEXT NOT NULL,
			linked_id INTEGER
		)',
		'CREATE INDEX IF NOT EXISTS entry_account_date ON entry (account_id, date, id)',
	];


	public function __construct(
		private readonly Explorer $database,
	) {
		parent::__construct();
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		foreach (self::Schema as $sql) {
			$this->database->query($sql);
		}
		$output->writeln('Schema is ready.');
		return self::SUCCESS;
	}
}
