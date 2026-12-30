<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests;

use Pierotto\AccountSecurity\Tests\Double\AdministratorProvider;
use Pierotto\AccountSecurity\Tests\Double\MemberProvider;
use Pierotto\AccountSecurity\Tests\Double\NamesTranslator;
use Pierotto\AccountSecurity\Tests\Double\TranslatedNamesProvider;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * An application where a service names the accounts of every group.
 */
final class NamesKernel extends TestKernel
{
    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        $services = $container->services();
        $services->set(NamesTranslator::class);
        foreach ([MemberProvider::class, AdministratorProvider::class] as $provider) {
            $services->set($provider)->autowire()->public();
            $services->set('names.' . $provider, TranslatedNamesProvider::class)
                ->args([service($provider), service(NamesTranslator::class)])
                ->autoconfigure();
        }
    }
}
