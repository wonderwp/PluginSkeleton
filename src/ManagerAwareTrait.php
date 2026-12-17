<?php

namespace WonderWp\Component\PluginSkeleton;

trait ManagerAwareTrait
{
    /** @var  AbstractManager */
    protected $manager;

    public function getManager(): ManagerInterface
    {
        if (!$this->manager instanceof ManagerInterface) {
            throw new \LogicException(sprintf(
                '%s has no manager. Register it with $manager->addService() (the manager injects itself) or call setManager() before getManager().',
                static::class
            ));
        }

        return $this->manager;
    }

    public function hasManager(): bool
    {
        return $this->manager instanceof ManagerInterface;
    }

    /**
     * @param mixed $manager
     *
     * @return static
     */
    public function setManager(ManagerInterface $manager): static
    {
        $this->manager = $manager;

        return $this;
    }
}
