<?php

namespace WonderWp\Component\CPT\Service;

use WonderWp\Component\CPT\Definition\CustomPostTypeInterface;
use WonderWp\Component\CPT\Exception\CustomPostTypeRegistrationException;
use WonderWp\Component\CPT\Response\CustomPostTypeRegistrationResponseInterface;
use WonderWp\Component\PluginSkeleton\Service\RegistrableInterface;

interface CustomPostTypeServiceInterface extends RegistrableInterface
{
    /**
     * @return CustomPostTypeInterface[]
     */
    public function getCustomPostTypes(): array;

    /**
     * @param string $key
     * @return CustomPostTypeInterface|null
     */
    public function getCustomPostType(string $key): ?CustomPostTypeInterface;

    /**
     * @param CustomPostTypeInterface $customPostType
     * @return $this
     */
    public function addCustomPostType(CustomPostTypeInterface $customPostType): static;

    /**
     * @param string $key
     * @return $this
     */
    public function removeCustomPostType(string $key): static;

    /**
     * @param CustomPostTypeInterface[] $customPostTypes
     * @return $this
     */
    public function setCustomPostTypes(array $customPostTypes): static;

    /**
     * Register all custom post types. Registration errors are not thrown: they are reported in
     * each CustomPostTypeRegistrationResponseInterface's error (see getMsgKey()/getError()).
     *
     * @return CustomPostTypeRegistrationResponseInterface[]
     */
    public function registerCustomPostTypes(): array;

    /**
     * Register a custom post type. A registration error (including CustomPostTypeRegistrationException)
     * is not thrown: it is reported in the returned response's error (see getMsgKey()/getError()).
     *
     * @param CustomPostTypeInterface $customPostType
     * @return CustomPostTypeRegistrationResponseInterface
     */
    public function registerCustomPostType(CustomPostTypeInterface $customPostType): CustomPostTypeRegistrationResponseInterface;
}
