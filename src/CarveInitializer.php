<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest;

use InvalidArgumentException;
use Tempest\Cache\Cache;
use Tempest\Container\Container;
use Tempest\Container\Initializer;
use Tempest\Container\Singleton;

final class CarveInitializer implements Initializer
{
    #[Singleton]
    public function initialize(Container $container): CarveRenderer
    {
        $config = $container->get(CarveConfig::class);
        $cache = $config->cacheEnabled ? $container->get(Cache::class, $config->cacheStore) : null;
        $factory = new ExtensionFactory();
        [$extensions, $keys] = $factory->resolve($config->extensions, $container);
        $resolver = $config->includeResolver === null ? null : $container->get($config->includeResolver);
        $named = [];
        foreach ($config->namedRenderers as $name => $namedConfig) {
            if ($namedConfig->namedRenderers !== []) {
                throw new InvalidArgumentException('Nested named Carve renderers are not supported.');
            }
            [$namedExtensions, $namedKeys] = $factory->resolve($namedConfig->extensions, $container);
            $namedCache = $namedConfig->cacheEnabled ? $container->get(Cache::class, $namedConfig->cacheStore) : null;
            $namedResolver = $namedConfig->includeResolver === null ? null : $container->get($namedConfig->includeResolver);
            $named[$name] = new CarveRenderer($namedConfig, $namedCache, $namedExtensions, includeResolver: $namedResolver, extensionKeys: $namedKeys);
        }

        return new CarveRenderer($config, $cache, $extensions, $named, $resolver, $keys);
    }
}
