<?php declare(strict_types=1);

use Act\InformationBar\Content\InformationBar\Aggregate\InformationBarTranslation\InformationBarTranslationDefinition;
use Act\InformationBar\Content\InformationBar\InformationBarDefinition;
use Act\InformationBar\Controller\InformationBarDefaultsController;
use Act\InformationBar\Controller\InformationBarPreviewController;
use Act\InformationBar\ScheduledTask\ScheduleCacheTask;
use Act\InformationBar\ScheduledTask\ScheduleCacheTaskHandler;
use Act\InformationBar\Service\BarDefaultsProvider;
use Act\InformationBar\Service\BarScheduleResolver;
use Act\InformationBar\Service\Countdown\CountdownViewFactory;
use Act\InformationBar\Service\InformationBarTextLoader;
use Act\InformationBar\Service\Text\BarTextFilter;
use Act\InformationBar\Subscriber\BarTextWriteSubscriber;
use Act\InformationBar\Subscriber\CacheInvalidationSubscriber;
use Act\InformationBar\Subscriber\InformationBarSubscriber;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();

    $services->set(InformationBarSubscriber::class)
        ->args([
            service(InformationBarTextLoader::class),
            service('event_dispatcher'),
            service(BarTextFilter::class),
            service(CountdownViewFactory::class),
            service('clock'),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(CacheInvalidationSubscriber::class)
        ->args([service(CacheInvalidator::class)])
        ->tag('kernel.event_subscriber');

    $services->set(BarTextFilter::class);

    $services->set(CountdownViewFactory::class)
        ->args([service(BarTextFilter::class)]);

    $services->set(BarTextWriteSubscriber::class)
        ->args([service(BarTextFilter::class)])
        ->tag('kernel.event_subscriber');

    $services->set(ScheduleCacheTask::class)
        ->tag('shopware.scheduled.task');

    $services->set(ScheduleCacheTaskHandler::class)
        ->args([
            service('scheduled_task.repository'),
            service('logger'),
            service(Connection::class),
            service(CacheInvalidator::class),
            service('clock'),
        ])
        ->tag('messenger.message_handler');

    $services->set(BarScheduleResolver::class);

    $services->set(BarDefaultsProvider::class)
        ->public()
        ->args([service(SystemConfigService::class)]);

    $services->set(InformationBarDefaultsController::class)
        ->public()
        ->args([service(BarDefaultsProvider::class)])
        ->call('setContainer', [service('service_container')]);

    $services->set(InformationBarPreviewController::class)
        ->public()
        ->args([service(BarTextFilter::class)])
        ->call('setContainer', [service('service_container')]);

    $services->set(InformationBarTextLoader::class)
        ->args([
            service('act_information_bar.repository'),
            service(BarScheduleResolver::class),
            service('clock'),
            service(BarDefaultsProvider::class),
        ]);

    $services->set(InformationBarDefinition::class)
        ->tag('shopware.entity.definition', ['entity' => 'act_information_bar']);

    $services->set(InformationBarTranslationDefinition::class)
        ->tag('shopware.entity.definition');
};
