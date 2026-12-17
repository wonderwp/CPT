<?php

namespace WonderWp\Component\CPT;

use WonderWp\Component\PluginSkeleton\Controller\AbstractPluginFrontendController;
use WonderWp\Component\PluginSkeleton\Exception\ServiceNotFoundException;
use WonderWp\Component\Repository\PostRepository;
use WonderWp\Component\Service\ServiceInterface;

/**
 * @deprecated Kept for existing CPT plugins (wwp-download, wwp-actu, wwp-event), will be removed
 * in a future major version. For new CPT plugins, do not build a custom PHP controller at all —
 * use WordPress's native Query Loop (the Query Loop block, or a template's native query loop) to
 * display your CPT's content.
 */
class CustomPostTypePublicController extends AbstractPluginFrontendController
{
    protected $customPostType;

    /**
     * @return mixed
     */
    public function getCustomPostType()
    {
        return $this->customPostType;
    }

    /**
     * @param mixed $customPostType
     *
     * @return static
     */
    public function setCustomPostType($customPostType)
    {
        $this->customPostType = $customPostType;

        return $this;
    }

    /** @inheritdoc */
    public function defaultAction(array $attributes = [])
    {
        return $this->listAction($attributes);
    }

    /**
     * Default List action
     *
     * Security contract: $attributes are raw shortcode attributes, controlled by any user able to
     * edit a post (Contributors included). Views receive them unescaped as $attributes and must
     * escape every output (esc_html, esc_attr, esc_url) and never use them to build paths or queries.
     *
     * @param array $attributes
     *
     * @return string
     * @throws \WonderWp\Component\PluginSkeleton\Exception\ViewNotFoundException
     */
    public function listAction(array $attributes = [])
    {
        $request = $this->request;
        $perPage = max(1, (int) $this->manager->getConfig('per_page', 10));
        $maxPage = intdiv(PHP_INT_MAX, $perPage);
        $page    = min(max(1, (int) $request->get('pageno', 1)), $maxPage);

        try {
            $filterService = $this->manager->getService(ServiceInterface::FILTER_SERVICE_NAME);
        } catch (ServiceNotFoundException $e) {
            try {
                // Legacy name kept for projects that declared it under the plural form.
                $filterService = $this->manager->getService('filters');
            } catch (ServiceNotFoundException $e2) {
                $filterService = null;
            }
        }
        $criterias = !empty($filterService) ? $filterService->prepareCriterias($request->request->all(), $attributes) : [];
        $criterias = $this->enforceListCriteriaFloor(is_array($criterias) ? $criterias : []);

        /** @var PostRepository $repository */
        $repository = $this->manager->getService(ServiceInterface::REPOSITORY_SERVICE_NAME);

        $posts = !empty($repository) ? $repository->findBy($criterias, null, $perPage, ($page - 1) * $perPage) : [];

        $view = $this->resolveViewName($attributes, 'list');

        $viewParams = [
            'posts'      => $posts,
            'attributes' => $attributes,
        ];

        return $this->renderView($view, $this->filterViewParams($viewParams));
    }

    protected function filterViewParams($viewParams)
    {
        return $viewParams;
    }

    /**
     * Criteria derived from request data or shortcode attributes must never widen visibility or
     * pagination beyond what this controller itself grants. Override to allow more explicitly.
     */
    protected function enforceListCriteriaFloor(array $criterias): array
    {
        // Pagination is owned by the controller.
        unset(
            $criterias['posts_per_page'],
            $criterias['numberposts'],
            $criterias['nopaging'],
            $criterias['offset'],
            $criterias['paged'],
            $criterias['perm'],
            $criterias['include']
        );

        // Only publicly viewable post types; otherwise the repository applies its own default.
        if (isset($criterias['post_type'])) {
            $types = array_values(array_filter(
                (array) $criterias['post_type'],
                static fn ($type) => is_string($type) && is_post_type_viewable($type)
            ));
            if (empty($types)) {
                unset($criterias['post_type']);
            } else {
                $criterias['post_type'] = $types;
            }
        }

        // Only public statuses. A requested status WordPress doesn't even register (a typo, or
        // the WP_Query keyword "any") is dropped rather than forced to "publish": the repository's
        // own default already resolves to "publish" once the key is absent.
        if (isset($criterias['post_status'])) {
            $requested = (array) $criterias['post_status'];
            $known     = array_intersect($requested, get_post_stati());

            if (empty($known)) {
                unset($criterias['post_status']);
            } else {
                $statuses = array_values(array_intersect($known, get_post_stati(['public' => true])));
                $criterias['post_status'] = $statuses ?: ['publish'];
            }
        }

        return $criterias;
    }

    /**
     * Default Detail View
     *
     * Security contract: $attributes are raw shortcode attributes, controlled by any user able to
     * edit a post (Contributors included). Views receive the resolved $post unescaped and must
     * escape every output (esc_html, esc_attr, esc_url) and never use $attributes to build paths or queries.
     *
     * @param array $attributes
     *
     * @return string
     * @throws \WonderWp\Component\PluginSkeleton\Exception\ViewNotFoundException
     */
    public function detailAction(array $attributes)
    {
        if (!empty($attributes['post'])) {
            $postId = absint($attributes['post']);
            $post   = $postId > 0 ? get_post($postId) : null;
            if (!$post instanceof \WP_Post || !$this->canDisplayPost($post)) {
                return '';
            }
        } else {
            global $post;
        }

        $view = $this->resolveViewName($attributes, 'detail');

        $viewParams = [
            'post' => $post,
        ];

        return $this->renderView($view, $viewParams);
    }

    /**
     * A post designated by a shortcode attribute (i.e. by any user able to edit a post) is only
     * rendered when the current visitor could read it on the front end.
     */
    protected function canDisplayPost(\WP_Post $post): bool
    {
        if (post_password_required($post)) {
            return false;
        }
        if (is_post_publicly_viewable($post)) {
            return true;
        }

        return current_user_can('read_post', $post->ID);
    }

    /**
     * Returns a view name that is safe to hand to renderView().
     *
     * The "vue" attribute comes from shortcode attributes, i.e. from any user able to edit a post
     * (Contributors included). Only [A-Za-z0-9_-] segments separated by "/" are accepted: no "..",
     * no ".", no absolute path, no trailing control character. A rejected value falls back to the
     * default view instead of raising an error, to avoid revealing anything about the rejection.
     */
    protected function resolveViewName(array $attributes, string $default): string
    {
        $view = $attributes['vue'] ?? '';
        if (!is_string($view) || $view === '') {
            return $default;
        }
        if (!preg_match('#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z#', $view)) {
            return $default;
        }

        return $view;
    }
}
