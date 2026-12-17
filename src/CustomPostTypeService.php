<?php

namespace WonderWp\Component\CPT;

use WonderWp\Component\CPT\Definition\CustomPostTypeInterface;
use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\Form\Field\BooleanField;
use WonderWp\Component\Form\Field\FieldInterface;
use WonderWp\Component\Form\FormInterface;
use WonderWp\Component\PluginSkeleton\AbstractManager;
use WonderWp\Component\Repository\PostRepository;
use WonderWp\Component\Service\AbstractService;
use WonderWp\Component\Service\ServiceInterface;

/**
 * @deprecated
 */
class CustomPostTypeService extends AbstractCustomPostTypeService
{
    /** @var CustomPostType */
    protected $customPostType;

    /**
     * CustomPostTypeService constructor.
     *
     * @param CustomPostType|null $customPostType
     * @param AbstractManager|null $manager
     */
    public function __construct(?CustomPostType $customPostType = null, ?AbstractManager $manager = null)
    {
        parent::__construct($manager);
        $this->customPostType = $customPostType;
    }

    /**
     * @return CustomPostType
     */
    public function getCustomPostType(string $key): ?CustomPostTypeInterface
    {
        return $this->customPostType;
    }

    /**
     * @param CustomPostType $customPostType
     *
     * @return static
     */
    public function setCustomPostType($customPostType)
    {
        $this->customPostType = $customPostType;

        return $this;
    }

    /**
     * Register shorthand method
     * @return $this
     */
    public function register()
    {
        return $this->customPostType->register();
    }

    // makeMetasAvailableInRestApi() removed: it was broken (ArgumentCountError on
    // getCustomPostType()) and, had it worked as written, would have exposed every meta
    // definition in REST with an always-false auth_callback. The parent's deprecated,
    // harmless stub (src/AbstractCustomPostTypeService.php) now applies instead (CPT-006).
}
