<?php

declare(strict_types=1);

namespace WonderWp\Component\CPT\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\CPT\Definition\CustomPostTypeInterface;
use WonderWp\Component\CPT\Response\CustomPostTypeRegistrationResponseInterface;
use WonderWp\Component\CPT\Service\AbstractCustomPostTypeService;
use WP_Error;
use WP_Post_Type;

final class AbstractCustomPostTypeServiceTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wwp_test_actions'] = [];
        $GLOBALS['wwp_test_filters'] = [];
        $GLOBALS['wwp_test_rewrite_rules'] = [];
        $GLOBALS['wwp_test_register_post_type_calls'] = [];
        unset($GLOBALS['wwp_test_register_post_type_return']);
    }

    public function testComputeAdditionalSlugsRewriteRulesReturnsEmptyWhenNoSlugs(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('book', ['public' => true]);

        $this->assertSame([], $service->exposeComputeAdditionalSlugsRewriteRules($cpt));
    }

    public function testComputeAdditionalSlugsRewriteRulesBuildsRulesForExtraSlugs(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('book', [
            'rewrite' => ['slugs' => ['livres']],
        ]);

        $rules = $service->exposeComputeAdditionalSlugsRewriteRules($cpt);

        $this->assertArrayHasKey('livres/([^/]+)/page/?([0-9]{1,})/?$', $rules);
        $this->assertSame(
            'index.php?book=$matches[1]&paged=$matches[2]',
            $rules['livres/([^/]+)/page/?([0-9]{1,})/?$']
        );
        $this->assertArrayHasKey('livres/([^/]+)(?:/([0-9]+))?/?$', $rules);
        $this->assertSame(
            'index.php?book=$matches[1]&page=$matches[2]',
            $rules['livres/([^/]+)(?:/([0-9]+))?/?$']
        );
    }

    // --- computeAdditionalSlugsRewriteRules()'s per-slug body, extracted for readability -------

    public function testBuildRewriteRulesForSlugSanitizesAndQuotesTheSlug(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('book', []);

        $rules = $service->exposeBuildRewriteRulesForSlug('a.b+c', $cpt, [], '');

        $this->assertArrayHasKey('a\-b\-c/([^/]+)/page/?([0-9]{1,})/?$', $rules);
        $this->assertSame(
            'index.php?book=$matches[1]&paged=$matches[2]',
            $rules['a\-b\-c/([^/]+)/page/?([0-9]{1,})/?$']
        );
        $this->assertArrayHasKey('a\-b\-c/([^/]+)(?:/([0-9]+))?/?$', $rules);
        $this->assertSame(
            'index.php?book=$matches[1]&page=$matches[2]',
            $rules['a\-b\-c/([^/]+)(?:/([0-9]+))?/?$']
        );
    }

    public function testBuildRewriteRulesForSlugAddsTheNegativeLookaheadWhenTheSlugIsAnArchiveSlug(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('event', []);

        $rules = $service->exposeBuildRewriteRulesForSlug('events', $cpt, ['events'], 'page(?:/|$)|feed(?:/|$)');

        $this->assertArrayHasKey('events/(?!page(?:/|$)|feed(?:/|$))([^/]+)(?:/([0-9]+))?/?$', $rules);
    }

    public function testComputeAdditionalSlugsRewriteRulesUsesNegativeLookaheadForArchiveSlug(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('event', [
            'has_archive' => true,
            'rewrite' => [
                'slug' => 'events',
                'slugs' => ['events'],
            ],
        ]);

        $rules = $service->exposeComputeAdditionalSlugsRewriteRules($cpt);
        $pattern = 'events/(?!page(?:/|$)|feed(?:/|$))([^/]+)(?:/([0-9]+))?/?$';

        $this->assertArrayHasKey($pattern, $rules);
    }

    public function testComputeAdditionalSlugsRewriteRulesAppliesSlugsFilter(): void
    {
        add_filter('wonderwp.customposttype.rewrite.slugs', static function (array $slugs): array {
            return ['filtered-slug'];
        });

        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('book', [
            'rewrite' => ['slugs' => ['ignored']],
        ]);

        $rules = $service->exposeComputeAdditionalSlugsRewriteRules($cpt);

        // preg_quote() escapes "-" (one of its default special characters) even though it is
        // harmless in a regex outside a character class.
        $this->assertArrayHasKey('filtered\-slug/([^/]+)(?:/([0-9]+))?/?$', $rules);
    }

    public function testPatchSinglePostRewriteRulesForPostTypeAddsLookaheadForArchiveSlug(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('event', [
            'has_archive' => 'events',
            'rewrite' => ['slug' => 'events'],
        ]);

        $originalRegex = 'events/([^/]+)(?:/([0-9]+))?/?$';
        $query = 'index.php?event=$matches[1]&page=$matches[2]';
        $rules = [$originalRegex => $query];

        $patched = $service->exposePatchSinglePostRewriteRulesForPostType($rules, $cpt);
        $expectedRegex = 'events/(?!page(?:/|$)|feed(?:/|$))([^/]+)(?:/([0-9]+))?/?$';

        $this->assertArrayNotHasKey($originalRegex, $patched);
        $this->assertArrayHasKey($expectedRegex, $patched);
        $this->assertSame($query, $patched[$expectedRegex]);
    }

    public function testPatchSinglePostRewriteRulesPreservesPositionBeforePageCatchall(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('event', [
            'has_archive' => true,
            'rewrite' => ['slug' => 'events'],
        ]);

        $originalRegex = 'events/([^/]+)(?:/([0-9]+))?/?$';
        $query = 'index.php?event=$matches[1]&page=$matches[2]';
        $pageCatchall = '(.?.+?)(?:/([0-9]+))?/?$';
        $pageQuery = 'index.php?pagename=$matches[1]&page=$matches[2]';

        $rules = [
            'events/?$' => 'index.php?post_type=event',
            $originalRegex => $query,
            $pageCatchall => $pageQuery,
        ];

        $patched = $service->exposePatchSinglePostRewriteRulesForPostType($rules, $cpt);
        $expectedRegex = 'events/(?!page(?:/|$)|feed(?:/|$))([^/]+)(?:/([0-9]+))?/?$';

        $this->assertSame(
            ['events/?$', $expectedRegex, $pageCatchall],
            array_keys($patched),
            'Patched single rule must stay before the page catch-all'
        );
    }

    public function testPatchRewriteRulesArraySkipsPostTypesWithoutArchive(): void
    {
        $service = new TestableCustomPostTypeService();
        $rules = ['sample/([^/]+)/?$' => 'index.php?post_type=sample'];

        $service->addCustomPostType(new StubCustomPostType('sample', ['public' => true]));

        $this->assertSame($rules, $service->patchRewriteRulesArray($rules));
    }

    public function testPatchRewriteRulesArrayPatchesWhenHasArchive(): void
    {
        $service = new TestableCustomPostTypeService();
        $service->addCustomPostType(new StubCustomPostType('event', [
            'has_archive' => true,
            'rewrite' => ['slug' => 'events'],
        ]));

        $originalRegex = 'events/([^/]+)(?:/([0-9]+))?/?$';
        $query = 'index.php?event=$matches[1]&page=$matches[2]';
        $input = [$originalRegex => $query];

        $patched = $service->patchRewriteRulesArray($input);
        $expectedRegex = 'events/(?!page(?:/|$)|feed(?:/|$))([^/]+)(?:/([0-9]+))?/?$';

        $this->assertArrayHasKey($expectedRegex, $patched);
    }

    public function testRegisterCustomPostTypeSuccess(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('book', ['public' => true]);

        $response = $service->registerCustomPostType($cpt);

        $this->assertSame(200, $response->getCode());
        $this->assertSame(CustomPostTypeRegistrationResponseInterface::SUCCESS, $response->getMsgKey());
        $this->assertInstanceOf(WP_Post_Type::class, $response->getWpRegistrationResult());
        $this->assertCount(1, $GLOBALS['wwp_test_register_post_type_calls']);
        $this->assertSame('book', $GLOBALS['wwp_test_register_post_type_calls'][0]['post_type']);
    }

    public function testRegisterCustomPostTypeMapsWpErrorToErrorResponse(): void
    {
        $GLOBALS['wwp_test_register_post_type_return'] = new WP_Error('invalid', 'Invalid post type');

        $service = new TestableCustomPostTypeService();
        $response = $service->registerCustomPostType(new StubCustomPostType('bad', []));

        $this->assertSame(CustomPostTypeRegistrationResponseInterface::ERROR, $response->getMsgKey());
        $this->assertSame(500, $response->getCode());
        $this->assertSame('Invalid post type', $response->getError()?->getMessage());
    }

    // --- D6: the original WP_Error was dropped on the way to the exception ---------------------

    public function testRegisterCustomPostTypeKeepsTheOriginalWpErrorOnTheException(): void
    {
        $wpError = new WP_Error('invalid', 'Invalid post type');
        $GLOBALS['wwp_test_register_post_type_return'] = $wpError;

        $service = new TestableCustomPostTypeService();
        $response = $service->registerCustomPostType(new StubCustomPostType('bad', []));

        $this->assertSame($wpError, $response->getError()?->getWpError());
    }

    public function testRegisterCustomPostTypeRegistersAdditionalRewriteRules(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('book', [
            'rewrite' => ['slugs' => ['livres']],
        ]);

        $service->registerCustomPostType($cpt);

        $this->assertNotEmpty($GLOBALS['wwp_test_rewrite_rules']);
        $this->assertSame('top', $GLOBALS['wwp_test_rewrite_rules'][0]['after']);
        $this->assertArrayNotHasKey('slugs', $GLOBALS['wwp_test_register_post_type_calls'][0]['args']['rewrite'] ?? []);
    }

    public function testRegisterCustomPostTypesRegistersRewriteRulesPatchFilterOnce(): void
    {
        $service = new TestableCustomPostTypeService();
        $service->addCustomPostType(new StubCustomPostType('a', ['public' => true]));
        $service->addCustomPostType(new StubCustomPostType('b', ['public' => true]));

        $service->registerCustomPostTypes();

        $this->assertCount(1, $GLOBALS['wwp_test_filters']['rewrite_rules_array'] ?? []);
        $this->assertCount(2, $GLOBALS['wwp_test_register_post_type_calls']);
    }

    // --- D2: the rewrite rules patch only ever reached the first service instance --------------

    public function testRegisterRewriteRulesPatchFilterRegistersForEachServiceInstance(): void
    {
        $firstService = new TestableCustomPostTypeService();
        $firstService->addCustomPostType(new StubCustomPostType('a', ['public' => true]));
        $firstService->registerCustomPostTypes();

        $secondService = new TestableCustomPostTypeService();
        $secondService->addCustomPostType(new StubCustomPostType('b', ['public' => true]));
        $secondService->registerCustomPostTypes();

        $this->assertCount(2, $GLOBALS['wwp_test_filters']['rewrite_rules_array'] ?? []);
    }

    // --- D2: has_archive === true without a custom rewrite.slug was not covered ----------------

    public function testGetArchiveRewriteSlugsFallsBackToThePostTypeKeyWhenHasArchiveHasNoCustomSlug(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('event', ['has_archive' => true]);

        $slugs = $service->exposeGetArchiveRewriteSlugs($cpt->getArgs(), $cpt);

        $this->assertSame(['event'], $slugs);
    }

    // --- D2: additional slugs were interpolated into the rewrite regex unsanitized -------------

    public function testComputeAdditionalSlugsRewriteRulesSanitizesSlugsWithSpecialCharacters(): void
    {
        $service = new TestableCustomPostTypeService();
        $cpt = new StubCustomPostType('book', [
            'rewrite' => ['slugs' => ['a.b+c']],
        ]);

        $rules = $service->exposeComputeAdditionalSlugsRewriteRules($cpt);

        $this->assertArrayHasKey('a\-b\-c/([^/]+)(?:/([0-9]+))?/?$', $rules);
        foreach (array_keys($rules) as $pattern) {
            $this->assertStringNotContainsString('a.b+c', $pattern);
        }
    }

    // --- D4 (constat 8): resolveDiscoveryPaths() used to read $this->manager with no guard -----

    public function testResolveDiscoveryPathsThrowsAnExplicitExceptionWhenNoManagerIsSet(): void
    {
        $service = new TestableCustomPostTypeService();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'CustomPostTypeService requires a manager to discover its post types. '
            . 'Call setManager() before autoload(), or register the service on "wwp.abstract_manager.run" as init.php does.'
        );

        $service->exposeResolveDiscoveryPaths();
    }
}

final class TestableCustomPostTypeService extends AbstractCustomPostTypeService
{
    public function register(): void
    {
    }

    public function exposeComputeAdditionalSlugsRewriteRules(CustomPostTypeInterface $customPostType): array
    {
        return $this->computeAdditionalSlugsRewriteRules($customPostType);
    }

    public function exposePatchSinglePostRewriteRulesForPostType(array $rules, CustomPostTypeInterface $customPostType): array
    {
        return $this->patchSinglePostRewriteRulesForPostType($rules, $customPostType);
    }

    public function exposeGetArchiveRewriteSlugs(array $cptOpts, CustomPostTypeInterface $customPostType): array
    {
        return $this->getArchiveRewriteSlugs($cptOpts, $customPostType);
    }

    public function exposeResolveDiscoveryPaths(array $discoveryPaths = []): array
    {
        return $this->resolveDiscoveryPaths($discoveryPaths);
    }

    public function exposeBuildRewriteRulesForSlug(
        string $slug,
        CustomPostTypeInterface $customPostType,
        array $archiveSlugs,
        string $reservedSlugPattern
    ): array {
        return $this->buildRewriteRulesForSlug($slug, $customPostType, $archiveSlugs, $reservedSlugPattern);
    }
}

final class StubCustomPostType implements CustomPostTypeInterface
{
    public function __construct(private string $key, private array $args)
    {
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function setKey(string $key): static
    {
        $this->key = $key;

        return $this;
    }

    public function getArgs(): array
    {
        return $this->args;
    }

    public function setArgs(array $args): static
    {
        $this->args = $args;

        return $this;
    }

    public function getArg(string $key): mixed
    {
        return $this->args[$key] ?? null;
    }

    public function setArg(string $key, mixed $value): static
    {
        $this->args[$key] = $value;

        return $this;
    }
}
