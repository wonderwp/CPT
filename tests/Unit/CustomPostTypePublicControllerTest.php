<?php

declare(strict_types=1);

namespace WonderWp\Component\CPT\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WonderWp\Component\CPT\CustomPostTypePublicController;
use WonderWp\Component\Service\ServiceInterface;

/**
 * Minimal request double: only what the controller reads (query via get(), POST body via ->request->all()).
 */
final class SpyRequest
{
    public SpyParameterBag $request;

    public function __construct(private array $query = [], array $post = [])
    {
        $this->request = new SpyParameterBag($post);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }
}

final class SpyParameterBag
{
    public function __construct(private array $data)
    {
    }

    public function all(): array
    {
        return $this->data;
    }
}

/**
 * Repository double: captures the arguments findBy() was called with, returns a fixed result.
 */
final class SpyPostRepository
{
    /** @var array<int, array{criteria: array, orderBy: ?array, limit: ?int, offset: ?int}> */
    public array $findByCalls = [];

    public function __construct(private array $posts = [])
    {
    }

    public function findBy(array $criteria, ?array $orderBy = null, ?int $limit = null, ?int $offset = null): array
    {
        $this->findByCalls[] = ['criteria' => $criteria, 'orderBy' => $orderBy, 'limit' => $limit, 'offset' => $offset];

        return $this->posts;
    }
}

/**
 * Manager double exposing only what the controller reads: config values and services.
 */
final class SpyManager
{
    public function __construct(
        private array $config = [],
        private array $services = []
    ) {
    }

    public function getConfig(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    public function getService(string $serviceType): mixed
    {
        if (!array_key_exists($serviceType, $this->services)) {
            throw new \WonderWp\Component\PluginSkeleton\Exception\ServiceNotFoundException(
                $serviceType,
                sprintf("Service '%s' not found", $serviceType)
            );
        }

        return $this->services[$serviceType];
    }
}

/**
 * Test double: bypasses the real constructor (no Container/Request singleton needed)
 * and spies on renderView() instead of actually including a view file.
 */
final class SpyCustomPostTypePublicController extends CustomPostTypePublicController
{
    /** @var array<int, array{view: string, params: array}> */
    public array $renderViewCalls = [];

    public function __construct($manager, $request)
    {
        $this->manager = $manager;
        $this->request = $request;
    }

    public function renderView($viewName, array $params = [])
    {
        $this->renderViewCalls[] = ['view' => $viewName, 'params' => $params];

        return '';
    }
}

final class CustomPostTypePublicControllerTest extends TestCase
{
    private function makeRequest(array $query = [], array $post = []): SpyRequest
    {
        return new SpyRequest($query, $post);
    }

    private function makeManager(array $config = [], ?SpyPostRepository $repository = null): SpyManager
    {
        return new SpyManager($config, [
            ServiceInterface::REPOSITORY_SERVICE_NAME => $repository ?? new SpyPostRepository(),
        ]);
    }

    // --- CPT-001: path traversal via the "vue" shortcode attribute ---------------------------

    public function testDetailActionRejectsPathTraversalInVueAttribute(): void
    {
        $controller = new SpyCustomPostTypePublicController(new SpyManager(), $this->makeRequest());

        $controller->detailAction(['vue' => '../../../../../wp-config']);

        self::assertSame('detail', $controller->renderViewCalls[0]['view']);
    }

    public function testListActionRejectsAbsolutePathInVueAttribute(): void
    {
        $controller = new SpyCustomPostTypePublicController($this->makeManager(), $this->makeRequest());

        $controller->listAction(['vue' => '/etc/passwd']);

        self::assertSame('list', $controller->renderViewCalls[0]['view']);
    }

    public function testListActionRejectsBackslashTraversalInVueAttribute(): void
    {
        $controller = new SpyCustomPostTypePublicController($this->makeManager(), $this->makeRequest());

        $controller->listAction(['vue' => "..\\x"]);

        self::assertSame('list', $controller->renderViewCalls[0]['view']);
    }

    public function testListActionRejectsTrailingNewlineInVueAttribute(): void
    {
        $controller = new SpyCustomPostTypePublicController($this->makeManager(), $this->makeRequest());

        $controller->listAction(['vue' => "list\n"]);

        self::assertSame('list', $controller->renderViewCalls[0]['view']);
    }

    public function testListActionAcceptsNestedViewName(): void
    {
        $controller = new SpyCustomPostTypePublicController($this->makeManager(), $this->makeRequest());

        $controller->listAction(['vue' => 'cards/compact']);

        self::assertSame('cards/compact', $controller->renderViewCalls[0]['view']);
    }

    // --- CPT-002: detailAction() renders any post designated by the "post" attribute (IDOR) -----

    protected function setUp(): void
    {
        $GLOBALS['wwp_test_posts']            = [];
        $GLOBALS['wwp_test_current_user_caps'] = [];
    }

    public function testDetailActionHidesUnreadableDraftFromAnonymousVisitor(): void
    {
        $GLOBALS['wwp_test_posts'][123] = new \WP_Post(123, 'draft');

        $controller = new SpyCustomPostTypePublicController(new SpyManager(), $this->makeRequest());

        $result = $controller->detailAction(['post' => '123']);

        self::assertSame('', $result);
        self::assertSame([], $controller->renderViewCalls);
    }

    public function testDetailActionHidesPasswordProtectedPost(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'publish', 'secret');

        $controller = new SpyCustomPostTypePublicController(new SpyManager(), $this->makeRequest());

        $result = $controller->detailAction(['post' => '5']);

        self::assertSame('', $result);
        self::assertSame([], $controller->renderViewCalls);
    }

    public function testDetailActionRendersPubliclyViewablePost(): void
    {
        $post                          = new \WP_Post(7, 'publish');
        $GLOBALS['wwp_test_posts'][7] = $post;

        $controller = new SpyCustomPostTypePublicController(new SpyManager(), $this->makeRequest());

        $controller->detailAction(['post' => '7']);

        self::assertSame($post, $controller->renderViewCalls[0]['params']['post']);
    }

    public function testDetailActionLetsAuthorPreviewTheirOwnDraft(): void
    {
        $GLOBALS['wwp_test_posts'][9]            = new \WP_Post(9, 'draft');
        $GLOBALS['wwp_test_current_user_caps']   = ['read_post'];

        $controller = new SpyCustomPostTypePublicController(new SpyManager(), $this->makeRequest());

        $controller->detailAction(['post' => '9']);

        self::assertSame(9, $controller->renderViewCalls[0]['params']['post']->ID);
    }

    // --- CPT-003: limit/offset swapped, unbounded pageno crashes with a TypeError --------------

    #[DataProvider('pageNumberProvider')]
    public function testListActionPassesLimitThenOffsetToTheRepository(string $pageno, int $expectedLimit, int $expectedOffset): void
    {
        $repository = new SpyPostRepository();
        $controller = new SpyCustomPostTypePublicController(
            $this->makeManager([], $repository),
            $this->makeRequest(['pageno' => $pageno])
        );

        $controller->listAction([]);

        self::assertSame($expectedLimit, $repository->findByCalls[0]['limit']);
        self::assertSame($expectedOffset, $repository->findByCalls[0]['offset']);
    }

    public static function pageNumberProvider(): array
    {
        return [
            'page 1'              => ['1', 10, 0],
            'page 3'              => ['3', 10, 20],
            'page 0 clamps to 1'  => ['0', 10, 0],
            'negative page'       => ['-5', 10, 0],
        ];
    }

    public function testListActionDoesNotCrashOnAHugePageNumber(): void
    {
        $repository = new SpyPostRepository();
        $controller = new SpyCustomPostTypePublicController(
            $this->makeManager([], $repository),
            $this->makeRequest(['pageno' => '99999999999999999999'])
        );

        $controller->listAction([]);

        self::assertIsInt($repository->findByCalls[0]['offset']);
    }
}
