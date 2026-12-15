<?php

declare(strict_types=1);

namespace Tmonier\SyliusPunchoutCxmlPlugin\DependencyInjection;

use Sylius\Bundle\CoreBundle\DependencyInjection\PrependDoctrineMigrationsTrait;
use Sylius\Bundle\ResourceBundle\DependencyInjection\Extension\AbstractResourceExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPunchoutCxmlPlugin\Workflow\PunchoutCompleteGuard;

final class TmonierSyliusPunchoutCxmlExtension extends AbstractResourceExtension implements PrependExtensionInterface
{
    use PrependDoctrineMigrationsTrait;

    /** tmonier/sylius-company-accounts-plugin: buyers can be attached to its companies (US-006). */
    public const COMPANY_ACCOUNTS_BUNDLE = \Tmonier\SyliusCompanyAccountsPlugin\TmonierSyliusCompanyAccountsPlugin::class;

    /** @var \Closure(string): bool */
    private readonly \Closure $interfaceExists;

    /**
     * @param (\Closure(string): bool)|null $interfaceExists
     */
    public function __construct(?\Closure $interfaceExists = null)
    {
        $this->interfaceExists = $interfaceExists ?? interface_exists(...);
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array{supplier_identity: array{domain: string, identity: string}, start_token_ttl: int, session_lifetime: int, replay_window: int, max_request_bytes: int, max_items_out: int, retention_days: int, log_bodies: bool, oci_allow_get: bool, keep_transferred_carts: bool, rate_limits: array<string, mixed>, allowed_extrinsics: list<string>, insecure_return_url_hosts: list<string>, driver: string, resources: array<string, mixed>} $config */
        $config = $this->processConfiguration(new Configuration(), $configs);

        $this->registerResources('tmonier_punchout', $config['driver'], $config['resources'], $container);

        foreach (['start_token_ttl', 'session_lifetime', 'replay_window', 'max_request_bytes', 'max_items_out', 'retention_days', 'log_bodies', 'oci_allow_get', 'keep_transferred_carts', 'allowed_extrinsics', 'insecure_return_url_hosts'] as $key) {
            $container->setParameter('tmonier_punchout.' . $key, $config[$key]);
        }

        $container->setParameter('tmonier_punchout.supplier_identity.domain', $config['supplier_identity']['domain']);
        $container->setParameter('tmonier_punchout.supplier_identity.identity', $config['supplier_identity']['identity']);

        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../../config'));
        $loader->load('services.php');

        /** @var array<string, class-string> $bundles */
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
        if (in_array(self::COMPANY_ACCOUNTS_BUNDLE, $bundles, true)) {
            $loader->load('services/company_accounts.php');
        }

        // HealthCheckInterface::class is only a string here: it does not load the interface, so a shop without the health plugin never hits a fatal error.
        if (($this->interfaceExists)(HealthCheckInterface::class)) {
            $loader->load('health_checks.php');
        }
    }

    public function prepend(ContainerBuilder $container): void
    {
        // Grids are processed before this extension is loaded.
        $configs = array_map(
            static fn (mixed $config): array => array_filter(array_intersect_key((array) $config, ['resources' => true]), static fn (mixed $value): bool => null !== $value),
            $container->getExtensionConfig($this->getAlias()),
        );
        /** @var array{resources: array<string, array{classes: array{model: string}}>} $config */
        $config = $this->processConfiguration(new Configuration(), $configs);
        foreach ($config['resources'] as $name => $resource) {
            $container->setParameter(sprintf('tmonier_punchout.model.%s.class', $name), $resource['classes']['model']);
        }

        $doctrineDir = dirname(__DIR__, 2) . '/config/doctrine';
        $container->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    // Single mapping entry with the plugin root namespace as prefix.
                    // File names use the "Subnamespace.ClassName.orm.xml" convention so that
                    // SimplifiedXmlDriver resolves them correctly (e.g. Buyer.Buyer.orm.xml →
                    // Tmonier\SyliusPunchoutCxmlPlugin\Buyer\Buyer).
                    // Using 'TmonierSyliusPunchoutCxmlPlugin' as key also opts out of Sylius
                    // CoreBundle's auto_mapping: true, which would otherwise register a spurious
                    // "Entity\" prefix for this bundle.
                    'TmonierSyliusPunchoutCxmlPlugin' => [
                        'type' => 'xml',
                        'dir' => $doctrineDir,
                        'prefix' => 'Tmonier\SyliusPunchoutCxmlPlugin',
                        'is_bundle' => false,
                    ],
                ],
            ],
        ]);

        // The same guard for applications still on the winzou state machine adapter.
        if ($container->hasExtension('winzou_state_machine')) {
            $container->prependExtensionConfig('winzou_state_machine', [
                'sylius_order_checkout' => ['callbacks' => ['guard' => ['tmonier_punchout_cart' => [
                    'on' => 'complete',
                    'do' => ['@' . PunchoutCompleteGuard::class, 'allows'],
                    'args' => ['object'],
                ]]]],
            ]);
        }

        // Rate limiters — only if symfony/rate-limiter is available
        if (interface_exists(RateLimiterFactoryInterface::class)) {
            /** @var array{rate_limits: array{setup: array{limit: int, interval: string}, authentication_failures: array{limit: int, interval: string}, authentication_failures_per_identity: array{limit: int, interval: string}, oci_entry: array{limit: int, interval: string}, order_requests: array{limit: int, interval: string}}} $limits */
            $limits = $this->processConfiguration(new Configuration(), array_map(
                static fn (mixed $c): array => array_filter(array_intersect_key((array) $c, ['rate_limits' => true]), static fn (mixed $value): bool => null !== $value),
                $container->getExtensionConfig($this->getAlias()),
            ));
            $limiter = static fn (int $limit, string $interval): array => [
                'policy' => 'sliding_window',
                'limit' => $limit,
                'interval' => $interval,
                'cache_pool' => 'cache.rate_limiter',
                'lock_factory' => 'lock.factory',
            ];
            $container->prependExtensionConfig('framework', ['lock' => ['enabled' => true, 'resources' => ['default' => ['flock']]]]);
            $container->prependExtensionConfig('framework', ['rate_limiter' => [
                'tmonier_punchout_setup' => $limiter($limits['rate_limits']['setup']['limit'], $limits['rate_limits']['setup']['interval']),
                'tmonier_punchout_authentication_failure' => $limiter($limits['rate_limits']['authentication_failures']['limit'], $limits['rate_limits']['authentication_failures']['interval']),
                'tmonier_punchout_identity_failure' => $limiter($limits['rate_limits']['authentication_failures_per_identity']['limit'], $limits['rate_limits']['authentication_failures_per_identity']['interval']),
                'tmonier_punchout_order_request' => $limiter($limits['rate_limits']['order_requests']['limit'], $limits['rate_limits']['order_requests']['interval']),
                'tmonier_punchout_oci_entry' => $limiter($limits['rate_limits']['oci_entry']['limit'], $limits['rate_limits']['oci_entry']['interval']),
            ]]);
        }

        $this->prependDoctrineMigrations($container);
    }

    public function getAlias(): string
    {
        return 'tmonier_sylius_punchout_cxml';
    }

    protected function getMigrationsNamespace(): string
    {
        return 'Tmonier\SyliusPunchoutCxmlPlugin\Migrations';
    }

    protected function getMigrationsDirectory(): string
    {
        return '@TmonierSyliusPunchoutCxmlPlugin/src/Migrations';
    }

    protected function getNamespacesOfMigrationsExecutedBefore(): array
    {
        return [
            'Sylius\Bundle\CoreBundle\Migrations',
        ];
    }
}
