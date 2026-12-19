<?php declare(strict_types = 1);

use Contributte\Middlewares\DI\MiddlewaresExtension;
use Contributte\Middlewares\DI\NetteMiddlewaresExtension;
use Contributte\Middlewares\IMiddleware;
use Contributte\Middlewares\Tracy\MiddlewaresPanel;
use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\ContainerBuilder;
use Contributte\Tester\Utils\Neonkit;
use Contributte\Tester\Utils\Notes;
use Nette\Bridges\HttpDI\HttpExtension;
use Nette\DI\Compiler;
use Nette\DI\CompilerExtension;
use Nette\DI\ContainerBuilder as NetteContainerBuilder;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\DI\ServiceCreationException;
use Nette\Http\Request;
use Nette\Http\RequestFactory;
use Tester\Assert;
use Tests\Fixtures\MutableExtension;
use Tracy\Bar;

require_once __DIR__ . '/../../bootstrap.php';

// Definition of middlewares
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('http', new HttpExtension());
			$compiler->addExtension('middleware', new NetteMiddlewaresExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				middleware:
					middlewares:
						- Tests\Fixtures\PassMiddleware
						- @middleware
				services:
					middleware: Tests\Fixtures\PassMiddleware
			NEON
			));
		})->build();

	Assert::count(2, $container->findByType(IMiddleware::class));
});

// Definition of middlewares
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('http', new HttpExtension());
			$compiler->addExtension('middleware', new MiddlewaresExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				middleware:
					middlewares:
						b: @middleware
						c: Tests\Fixtures\CompositeMiddleware([
							Tests\Fixtures\PassMiddleware(),
							Tests\Fixtures\PassMiddleware(),
							Tests\Fixtures\PassMiddleware()
						])
				services:
					middleware: Tests\Fixtures\PassMiddleware
			NEON
			));
		})->build();

	Assert::count(2, $container->findByType(IMiddleware::class));
});

// Misssing nette/http request
Toolkit::test(function (): void {
	Assert::throws(function (): void {
		ContainerBuilder::of()
			->withCompiler(function (Compiler $compiler): void {
				$compiler->addExtension('middleware', new NetteMiddlewaresExtension());
			})->build();
	}, ServiceCreationException::class, 'Extension needs service Nette\Http\Request. Do you have nette/http in composer file?');
});

// Misssing nette/http response
Toolkit::test(function (): void {
	Assert::throws(function (): void {
		ContainerBuilder::of()
			->withCompiler(function (Compiler $compiler): void {
				$mutable = new MutableExtension();
				$mutable->onLoad[] = function (CompilerExtension $ext, NetteContainerBuilder $builder): void {
					$builder->addDefinition($ext->prefix('request'))
						->setType(Request::class)
						->setFactory(RequestFactory::class . '::createHttpRequest');
				};
				$compiler->addExtension('x', $mutable);
				$compiler->addExtension('middleware', new NetteMiddlewaresExtension());
			})->build();
	}, ServiceCreationException::class, 'Extension needs service Nette\Http\Response. Do you have nette/http in composer file?');
});

// Priority middlewares
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('http', new HttpExtension());
			$compiler->addExtension('middleware', new MiddlewaresExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				services:
					foo1: {class: Tests\Fixtures\PassMiddleware, tags: {middleware: {priority: 100}}}
					foo2: {class: Tests\Fixtures\PassMiddleware, tags: {middleware: {priority: 200}}}
					foo3: {class: Tests\Fixtures\PassMiddleware, tags: {middleware: {priority: 300}}}
			NEON
			));
		})->build();

	Assert::count(3, $container->findByType(IMiddleware::class));
	Assert::count(3, $container->findByTag(MiddlewaresExtension::MIDDLEWARE_TAG));

	$search = $container->findByTag(MiddlewaresExtension::MIDDLEWARE_TAG);

	Assert::equal(['priority' => 100], $search['foo1']);
	Assert::equal(['priority' => 200], $search['foo2']);
	Assert::equal(['priority' => 300], $search['foo3']);
});

// Tagged middlewares are added to the chain sorted by priority, the default priority is 10
Toolkit::test(function (): void {
	ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('http', new HttpExtension());
			$compiler->addExtension('middleware', new MiddlewaresExtension());
			$mutable = new MutableExtension();
			$mutable->onBefore[] = function (CompilerExtension $ext, NetteContainerBuilder $builder): void {
				$chain = $builder->getDefinition('middleware.chain');
				assert($chain instanceof ServiceDefinition);

				foreach ($chain->getSetup() as $setup) {
					$service = $setup->arguments[0];
					assert($service instanceof ServiceDefinition);
					Notes::add((string) $service->getName());
				}
			};
			$compiler->addExtension('x', $mutable);
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				services:
					foo1: {class: Tests\Fixtures\PassMiddleware, tags: {middleware: {priority: 300}}}
					foo2: {class: Tests\Fixtures\PassMiddleware, tags: {middleware: []}}
					foo3: {class: Tests\Fixtures\PassMiddleware, tags: {middleware: {priority: 5}}}
					foo4: {class: Tests\Fixtures\PassMiddleware, tags: {middleware: {priority: 100}}}
			NEON
			));
		})->build();

	Assert::same(['foo3', 'foo2', 'foo4', 'foo1'], Notes::fetch());
});

// Debug mode without Tracy
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('http', new HttpExtension());
			$compiler->addExtension('middleware', new MiddlewaresExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				middleware:
					debug: true
					middlewares:
						- Tests\Fixtures\PassMiddleware
			NEON
			));
		})->build();

	Assert::noError(fn () => $container->initialize());
	Assert::count(1, $container->findByType(IMiddleware::class));
});

// Debug mode with Tracy, panel is added to the bar regardless of its service name
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(function (Compiler $compiler): void {
			$compiler->addExtension('http', new HttpExtension());
			$compiler->addExtension('middleware', new MiddlewaresExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				middleware:
					debug: true
					middlewares:
						- Tests\Fixtures\PassMiddleware
				services:
					customBar: Tracy\Bar
			NEON
			));
		})->build();
	$container->initialize();

	Assert::type(MiddlewaresPanel::class, $container->getByType(Bar::class)->getPanel(MiddlewaresPanel::class));
});
