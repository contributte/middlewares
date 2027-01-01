<?php declare(strict_types = 1);

use Contributte\Middlewares\Exception\InvalidStateException;
use Contributte\Middlewares\Tracy\DebugChainBuilder;
use Contributte\Middlewares\Tracy\MiddlewaresPanel;
use Contributte\Psr7\Psr7ResponseFactory;
use Contributte\Psr7\Psr7ServerRequestFactory;
use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\Notes;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tester\Assert;
use Tests\Fixtures\CompositeMiddleware;
use Tests\Fixtures\PassMiddleware;

require_once __DIR__ . '/../../bootstrap.php';

// Middlewares are called in the order they were added and counted
Toolkit::test(function (): void {
	$builder = new DebugChainBuilder();

	foreach (['A', 'B'] as $name) {
		$builder->add(function (ServerRequestInterface $request, ResponseInterface $response, callable $next) use ($name): ResponseInterface {
			Notes::add($name);

			return $next($request, $response);
		});
	}

	$chain = $builder->create(function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
		Notes::add('leaf');

		return $response->withStatus(204);
	});

	Assert::same(0, $builder->getUsedCount());
	Assert::count(2, $builder->getAll());

	$response = $chain(Psr7ServerRequestFactory::fromSuperGlobal(), Psr7ResponseFactory::fromGlobal());

	Assert::same(204, $response->getStatusCode());
	Assert::same(['A', 'B', 'leaf'], Notes::fetch());
	Assert::same(2, $builder->getUsedCount());
});

// At least one middleware is required
Toolkit::test(function (): void {
	Assert::exception(
		static fn () => (new DebugChainBuilder())->create(),
		InvalidStateException::class,
		'At least one middleware is needed'
	);
});

// Panel is empty until the chain is used, then it shows which middlewares were called
Toolkit::test(function (): void {
	$builder = new DebugChainBuilder();
	$builder->add(new PassMiddleware());
	$builder->add(fn (ServerRequestInterface $request, ResponseInterface $response, callable $next): ResponseInterface => $response);
	$builder->add(new CompositeMiddleware([]));
	$panel = new MiddlewaresPanel($builder);

	Assert::same('', $panel->getTab());
	Assert::same('', $panel->getPanel());

	$builder->create()(Psr7ServerRequestFactory::fromSuperGlobal(), Psr7ResponseFactory::fromGlobal());

	Assert::contains('<svg', $panel->getTab());

	// Dumps are written directly to the output in CLI
	ob_start();
	$html = $panel->getPanel();
	ob_end_clean();

	Assert::match('%A%' . PassMiddleware::class . '%A%Closure%A%' . CompositeMiddleware::class . '%A%', $html);
	Assert::same(2, substr_count($html, '#388E3C'));
	Assert::same(1, substr_count($html, '#DD2C00'));
});
