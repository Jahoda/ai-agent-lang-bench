<?php declare(strict_types=1);

namespace App;

use Nette;
use Nette\Bootstrap\Configurator;


class Bootstrap
{
	private readonly Configurator $configurator;
	private readonly string $rootDir;


	public function __construct()
	{
		$this->rootDir = dirname(__DIR__);
		$this->configurator = new Configurator;
		$this->configurator->setTempDirectory($this->rootDir . '/temp');
	}


	public function bootWebApplication(): Nette\DI\Container
	{
		$this->initializeEnvironment();
		$this->setupContainer();
		return $this->configurator->createContainer();
	}


	public function bootConsoleApplication(): Nette\DI\Container
	{
		$this->configurator->setDebugMode(false);
		$this->setupContainer();
		return $this->configurator->createContainer();
	}


	public function initializeEnvironment(): void
	{
		// JSON API: never let Tracy render HTML error pages, errors are logged instead
		$this->configurator->setDebugMode(false);
		$this->configurator->enableTracy($this->rootDir . '/log');
	}


	private function setupContainer(): void
	{
		$configDir = $this->rootDir . '/config';
		$this->configurator->createRobotLoader()
			->addDirectory(__DIR__)
			->register();

		$this->configurator->addConfig($configDir . '/common.neon');
		$this->configurator->addConfig($configDir . '/services.neon');

		$dataPath = getenv('LEDGER_DATA_PATH');
		$this->configurator->addDynamicParameters([
			'dataPath' => is_string($dataPath) && $dataPath !== ''
				? $dataPath
				: $this->rootDir . '/data/ledger.sqlite',
		]);
	}
}
