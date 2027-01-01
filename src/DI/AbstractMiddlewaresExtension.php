<?php declare(strict_types = 1);

namespace Contributte\Middlewares\DI;

use Contributte\Middlewares\Exception\InvalidStateException;
use Contributte\Middlewares\Tracy\DebugChainBuilder;
use Contributte\Middlewares\Tracy\MiddlewaresPanel;
use Contributte\Middlewares\Utils\ChainBuilder;
use Nette\DI\CompilerExtension;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\DI\Definitions\Statement;
use Nette\PhpGenerator\ClassType;
use Nette\Schema\Expect;
use Nette\Schema\Schema;
use Override;
use stdClass;
use Tracy\Bar;
use Tracy\IBarPanel;

/**
 * @method stdClass getConfig()
 */
abstract class AbstractMiddlewaresExtension extends CompilerExtension
{

	public const string MIDDLEWARE_TAG = 'middleware';

	#[Override]
	public function getConfigSchema(): Schema
	{
		return Expect::structure([
			'middlewares' => Expect::arrayOf(
				Expect::anyOf(Expect::string(), Expect::type(Statement::class))
			),
			'debug' => Expect::bool(false),
		]);
	}

	#[Override]
	public function loadConfiguration(): void
	{
		$builder = $this->getContainerBuilder();
		$config = $this->getConfig();

		// Register middleware chain builder
		$chain = $builder->addDefinition($this->prefix('chain'))
			->setAutowired(false);

		if (!$config->debug) {
			$chain->setFactory(ChainBuilder::class);
		} else {
			$chain->setFactory(DebugChainBuilder::class);

			// Tracy is optional
			if (interface_exists(IBarPanel::class)) {
				$builder->addDefinition($this->prefix('middlewaresPanel'))
					->setFactory(MiddlewaresPanel::class, [$chain]);
			}
		}
	}

	#[Override]
	public function beforeCompile(): void
	{
		$builder = $this->getContainerBuilder();
		$config = $this->getConfig();

		// Compile defined middlewares
		if ($config->middlewares !== []) {
			$this->compileDefinedMiddlewares();

			return;
		}

		// Compile tagged middlewares
		if ($builder->findByTag(self::MIDDLEWARE_TAG) !== []) {
			$this->compileTaggedMiddlewares();

			return;
		}

		throw new InvalidStateException('There must be at least one middleware registered or added by tag.');
	}

	#[Override]
	public function afterCompile(ClassType $class): void
	{
		$config = $this->getConfig();

		if (!$config->debug) {
			return;
		}

		// Tracy is optional
		$bar = $this->getContainerBuilder()->getByType(Bar::class);

		if ($bar === null) {
			return;
		}

		$initialize = $class->getMethod('initialize');
		$initialize->addBody(
			'$this->getService(?)->addPanel($this->getService(?));',
			[$bar, $this->prefix('middlewaresPanel')]
		);
	}

	private function compileDefinedMiddlewares(): void
	{
		$builder = $this->getContainerBuilder();
		$config = $this->getConfig();

		// Obtain middleware chain builder
		$chain = $builder->getDefinition($this->prefix('chain'));
		assert($chain instanceof ServiceDefinition);

		// Add middleware services to chain
		$counter = 0;
		foreach ($config->middlewares as $service) {
			if (is_string($service) && str_starts_with($service, '@')) {
				// Re-use existing service
				$middlewareDef = $builder->getDefinition(substr($service, 1));
			} elseif ($service instanceof Statement || is_string($service)) {
				// Create middleware as service
				$middlewareDef = $builder->addDefinition($this->prefix('middleware' . $counter++))
					->setFactory($service);
			} else {
				throw new InvalidStateException('Unsupported middleware definition');
			}

			// Append to chain of middlewares
			$chain->addSetup('add', [$middlewareDef]);
		}
	}

	private function compileTaggedMiddlewares(): void
	{
		$builder = $this->getContainerBuilder();

		// Find all definitions by tag
		$definitions = $builder->findByTag(self::MIDDLEWARE_TAG);

		// Ensure we have at least 1 service
		if ($definitions === []) {
			throw new InvalidStateException(sprintf('No services with tag "%s"', self::MIDDLEWARE_TAG));
		}

		// Sort by priority
		$priority = static fn (mixed $tag): mixed => is_array($tag) ? $tag['priority'] ?? 10 : 10;
		uasort($definitions, static fn (mixed $a, mixed $b): int => $priority($a) <=> $priority($b));

		// Obtain middleware chain builder
		$chain = $builder->getDefinition($this->prefix('chain'));
		assert($chain instanceof ServiceDefinition);

		// Add middleware services to chain
		foreach ($definitions as $name => $tag) {
			// Append to chain of middlewares
			$chain->addSetup('add', [$builder->getDefinition($name)]);
		}
	}

}
