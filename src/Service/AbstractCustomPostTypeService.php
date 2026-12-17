<?php

namespace WonderWp\Component\CPT\Service;

use WonderWp\Component\CPT\Definition\CustomPostTypeInterface;
use WonderWp\Component\CPT\Exception\CustomPostTypeRegistrationException;
use WonderWp\Component\CPT\Response\CustomPostTypeRegistrationResponse;
use WonderWp\Component\CPT\Response\CustomPostTypeRegistrationResponseInterface;
use WonderWp\Component\Service\Traits\HasAutoloadingCapabilities;
use WonderWp\Component\CPT\Traits\HasCustomPostTypeAutoloader;
use WonderWp\Component\Service\AbstractService;

abstract class AbstractCustomPostTypeService extends AbstractService implements CustomPostTypeServiceInterface
{
    use HasAutoloadingCapabilities, HasCustomPostTypeAutoloader {
        HasCustomPostTypeAutoloader::resolveDiscoveryPaths insteadof HasAutoloadingCapabilities;
        HasCustomPostTypeAutoloader::afterAutoload insteadof HasAutoloadingCapabilities;
    }
    /** @var CustomPostTypeInterface[] */
    protected $customPostTypes = [];

    private bool $rewriteRulesPatchFilterRegistered = false;

    //========================================================================================================//
    // Getters and Setters
    //========================================================================================================//

    /** @inheritDoc */
    public function getCustomPostTypes(): array
    {
        return $this->customPostTypes;
    }

    /** @inheritDoc */
    public function getCustomPostType(string $key): ?CustomPostTypeInterface
    {
        return $this->customPostTypes[$key] ?? null;
    }

    /** @inheritDoc */
    public function addCustomPostType(CustomPostTypeInterface $customPostType): static
    {
        $this->customPostTypes[$customPostType->getKey()] = $customPostType;
        return $this;
    }

    /** @inheritDoc */
    public function removeCustomPostType(string $key): static
    {
        if (isset($this->customPostTypes[$key])) {
            unset($this->customPostTypes[$key]);
        }
        return $this;
    }

    /** @inheritDoc */
    public function setCustomPostTypes(array $customPostTypes): static
    {
        $this->customPostTypes = $customPostTypes;
        return $this;
    }

    //========================================================================================================//
    // Registration methods
    //========================================================================================================//

    /** @inheritDoc */
    public function registerCustomPostTypes(): array
    {
        $this->registerRewriteRulesPatchFilter();

        $responses = [];

        foreach ($this->customPostTypes as $customPostType) {
            $responses[$customPostType->getKey()] = $this->registerCustomPostType($customPostType);
        }

        return $responses;
    }

    /** @inheritDoc */
    public function registerCustomPostType(CustomPostTypeInterface $customPostType): CustomPostTypeRegistrationResponseInterface
    {
        try {
            $cptOpts = $customPostType->getArgs();
            if (!empty($cptOpts['rewrite']) && !empty($cptOpts['rewrite']['slugs']) && is_array($cptOpts['rewrite']['slugs'])) {
                unset($cptOpts['rewrite']['slugs']);
                $slugRewriteRules = $this->computeAdditionalSlugsRewriteRules($customPostType);
                if (!empty($slugRewriteRules)) {
                    $this->registerAdditionalRewriteRules($slugRewriteRules, 'top');
                }
            }

            $wpRes = register_post_type($customPostType->getKey(), $cptOpts);

            if ($wpRes instanceof \WP_Error) {
                $wpCode = $wpRes->get_error_code();
                $exceptionCode = is_numeric($wpCode) ? (int) $wpCode : 500;
                $exception = new CustomPostTypeRegistrationException($wpRes->get_error_message(), $exceptionCode);
                $exception->setWpError($wpRes);
                throw $exception;
            } else {
                $response = new CustomPostTypeRegistrationResponse(200, CustomPostTypeRegistrationResponseInterface::SUCCESS);
                $response->setWpRegistrationResult($wpRes);
            }
        } catch (\Exception $e) {
            $errorCode = is_int($e->getCode()) ? $e->getCode() : 500;
            $response = new CustomPostTypeRegistrationResponse($errorCode, CustomPostTypeRegistrationResponseInterface::ERROR);
            $response->setError($e);
        }

        return $response;
    }

    protected function registerRewriteRulesPatchFilter(): void
    {
        if ($this->rewriteRulesPatchFilterRegistered) {
            return;
        }

        add_filter('rewrite_rules_array', [$this, 'patchRewriteRulesArray']);
        $this->rewriteRulesPatchFilterRegistered = true;
    }

    public function patchRewriteRulesArray(array $rules): array
    {
        foreach ($this->customPostTypes as $customPostType) {
            $cptOpts = $customPostType->getArgs();

            if (empty($cptOpts['has_archive'])) {
                continue;
            }

            $rules = $this->patchSinglePostRewriteRulesForPostType($rules, $customPostType);
        }

        return $rules;
    }

    protected function computeAdditionalSlugsRewriteRules(CustomPostTypeInterface $customPostType): array
    {
        $cptOpts = $customPostType->getArgs();
        $rewriteSlugs = !empty($cptOpts['rewrite']['slugs']) && is_array($cptOpts['rewrite']['slugs'])
            ? $cptOpts['rewrite']['slugs']
            : [];

        if (empty($rewriteSlugs)) {
            return [];
        }

        $rewriteSlugs = apply_filters('wonderwp.customposttype.rewrite.slugs', $rewriteSlugs, $customPostType);

        if (empty($rewriteSlugs)) {
            return [];
        }

        $archiveSlugs = $this->getArchiveRewriteSlugs($cptOpts, $customPostType);
        $reservedSlugPattern = $this->getReservedSlugNegativeLookaheadPattern($customPostType);
        $rules = [];

        foreach ($rewriteSlugs as $slug) {
            $rules += $this->buildRewriteRulesForSlug($slug, $customPostType, $archiveSlugs, $reservedSlugPattern);
        }

        return $rules;
    }

    /**
     * Build the paginated-archive and single-post rewrite rules for one extra slug.
     *
     * @param string[] $archiveSlugs
     */
    protected function buildRewriteRulesForSlug(
        string $slug,
        CustomPostTypeInterface $customPostType,
        array $archiveSlugs,
        string $reservedSlugPattern
    ): array {
        $quotedSlug = preg_quote(sanitize_title($slug), '#');
        $key = $customPostType->getKey();

        $rules = [
            $quotedSlug . '/([^/]+)/page/?([0-9]{1,})/?$' => 'index.php?' . $key . '=$matches[1]&paged=$matches[2]',
        ];

        $singlePostPattern = $quotedSlug . '/([^/]+)(?:/([0-9]+))?/?$';
        if ($this->isArchiveRewriteSlug($slug, $archiveSlugs)) {
            $singlePostPattern = $quotedSlug . '/(?!' . $reservedSlugPattern . ')([^/]+)(?:/([0-9]+))?/?$';
        }

        $rules[$singlePostPattern] = 'index.php?' . $key . '=$matches[1]&page=$matches[2]';

        return $rules;
    }

    protected function patchSinglePostRewriteRulesForPostType(array $rules, CustomPostTypeInterface $customPostType): array
    {
        $cptOpts = $customPostType->getArgs();
        $archiveSlugs = $this->getArchiveRewriteSlugs($cptOpts, $customPostType);
        $reservedSlugPattern = $this->getReservedSlugNegativeLookaheadPattern($customPostType);
        $singlePostQuery = 'index.php?' . $customPostType->getKey() . '=$matches[1]&page=$matches[2]';

        foreach ($rules as $regex => $query) {
            if ($query !== $singlePostQuery || str_contains($regex, '(?!')) {
                continue;
            }

            foreach ($archiveSlugs as $archiveSlug) {
                $newRegex = $this->injectReservedSlugLookahead($regex, $archiveSlug, $reservedSlugPattern);
                if ($newRegex === null) {
                    continue;
                }

                // Preserve position: unset()+append would push the rule after WordPress'
                // page catch-all and break /{archive}/{slug}/ singles (matched as pagename → 404).
                $reordered = [];
                foreach ($rules as $existingRegex => $existingQuery) {
                    if ($existingRegex === $regex) {
                        $reordered[$newRegex] = $query;
                        continue;
                    }
                    $reordered[$existingRegex] = $existingQuery;
                }
                $rules = $reordered;
                break;
            }
        }

        return $rules;
    }

    /**
     * Inject a negative lookahead for reserved archive sub-slugs into a WP single-post rewrite rule.
     *
     * @return string|null Patched regex, or null when the rule does not match the expected WP shape.
     */
    protected function injectReservedSlugLookahead(
        string $regex,
        string $archiveSlug,
        string $reservedSlugPattern
    ): ?string {
        if (!str_starts_with($regex, $archiveSlug . '/')) {
            return null;
        }

        $newRegex = preg_replace(
            '#^' . preg_quote($archiveSlug, '#') . '/\(\[\^/\]\+\)(\(\?:/\(\[0-9\]\+\)\)\?/\?\$)$#',
            $archiveSlug . '/(?!' . $reservedSlugPattern . ')([^/]+)$1',
            $regex
        );

        if (!is_string($newRegex) || $newRegex === $regex) {
            return null;
        }

        return $newRegex;
    }

    protected function getReservedSlugNegativeLookaheadPattern(CustomPostTypeInterface $customPostType): string
    {
        $reservedSlugs = apply_filters(
            'wonderwp.customposttype.rewrite.reserved-slugs',
            ['page', 'feed'],
            $customPostType
        );

        $parts = array_map(static function ($slug) {
            return preg_quote(sanitize_title($slug), '#') . '(?:/|$)';
        }, $reservedSlugs);

        return implode('|', $parts);
    }

    protected function isArchiveRewriteSlug(string $slug, array $archiveSlugs): bool
    {
        return in_array(sanitize_title($slug), $archiveSlugs, true);
    }

    protected function getArchiveRewriteSlugs(array $cptOpts, CustomPostTypeInterface $customPostType): array
    {
        $slugs = [];

        if (!empty($cptOpts['has_archive'])) {
            if (is_string($cptOpts['has_archive'])) {
                $slugs[] = sanitize_title($cptOpts['has_archive']);
            }

            if (!empty($cptOpts['rewrite']['slug'])) {
                $slugs[] = sanitize_title($cptOpts['rewrite']['slug']);
            }

            if (empty($slugs)) {
                // has_archive === true with no custom slug: WordPress itself defaults the
                // archive slug to the post type key.
                $slugs[] = sanitize_title($customPostType->getKey());
            }
        }

        $archiveSlug = apply_filters('wonderwp.customposttype.archive.slug', '', $customPostType, $cptOpts);
        if (!empty($archiveSlug)) {
            $slugs[] = sanitize_title($archiveSlug);
        }

        return array_values(array_unique(array_filter($slugs)));
    }

    protected function registerAdditionalRewriteRules(array $rewriteRules, $after = 'bottom')
    {
        if (!empty($rewriteRules)) {
            foreach ($rewriteRules as $ruleCondition => $ruleDestination) {
                add_rewrite_rule($ruleCondition, $ruleDestination, $after);
            }
        }
    }
}
