<?php declare(strict_types=1);

namespace Act\InformationBar\Tests\Integration;

use Act\InformationBar\ActInformationBar;
use Act\InformationBar\Migration\Migration1787000000AddScheduleAndStylingColumns;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Test\TestCaseBase\KernelTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * DDL commits implicitly, so this test runs without the transaction wrapper of
 * IntegrationTestBehaviour and restores schema and data itself.
 *
 * @internal
 */
final class PluginUninstallTest extends TestCase
{
    use KernelTestBehaviour;

    private const TABLES = ['act_information_bar', 'act_information_bar_translation'];

    protected function setUp(): void
    {
        $this->removeData();
    }

    protected function tearDown(): void
    {
        $this->connection()->executeStatement(
            'DELETE FROM `system_config` WHERE `configuration_key` LIKE \'ActInformationBar.%\''
        );
        $this->runAllMigrations();
        $this->removeData();
    }

    public function testUninstallRemovesTablesAndAllSettings(): void
    {
        $this->insertBar('Gepflegt', '#222222', 'Neuer Text');
        $this->writeConfig('config.message', 'Alter Text');
        $this->writeConfig('defaults.textColor', '#333333');
        $this->writeConfig('defaults.textColor', '#444444', $this->salesChannelId());

        $this->uninstall(keepUserData: false);

        self::assertSame([], $this->existingTables());
        self::assertSame([], $this->configValues());

        $this->runAllMigrations();

        self::assertSame(self::TABLES, $this->existingTables());
        self::assertSame(0, $this->barCount(), 'A reinstall must not bring old texts back');
    }

    public function testUninstallKeepsTheDataWhenAsked(): void
    {
        $this->insertBar('Gepflegt', '#222222', 'Neuer Text');
        $this->writeConfig('defaults.textColor', '#333333');

        $this->uninstall(keepUserData: true);

        self::assertSame(self::TABLES, $this->existingTables());
        self::assertSame(1, $this->barCount());
        self::assertSame(['ActInformationBar.defaults.textColor' => '{"_value": "#333333"}'], $this->configValues());
    }

    /**
     * Up to 1.7.3 an uninstall dropped the migration records but left the tables behind.
     */
    public function testAllMigrationsRunAgainOnExistingTables(): void
    {
        $before = $this->schema();

        $this->runAllMigrations();

        self::assertSame($before, $this->schema());
    }

    public function testRerunningTheMigrationsKeepsEditedBarsAndDefaults(): void
    {
        $this->insertBar('Gepflegt', '#222222', 'Neuer Text');
        $this->writeConfig('config.message', 'Alter Text');
        $this->writeConfig('config.textColor', '#111111');
        $this->writeConfig('defaults.textColor', '#333333');

        $this->runAllMigrations();

        self::assertSame(
            [['name' => 'Gepflegt', 'text_color' => '#222222', 'message' => 'Neuer Text']],
            $this->connection()->fetchAllAssociative(
                'SELECT b.`name`, b.`text_color`, t.`message` FROM `act_information_bar` b
                 LEFT JOIN `act_information_bar_translation` t ON t.`act_information_bar_id` = b.`id`'
            )
        );
        self::assertSame('{"_value": "#333333"}', $this->configValues()['ActInformationBar.defaults.textColor']);
    }

    public function testRerunningTheMigrationsDoesNotRestoreDeletedBars(): void
    {
        $this->writeConfig('config.message', 'Alter Text');

        $this->runAllMigrations();

        self::assertSame(0, $this->barCount());
    }

    public function testScheduleMigrationFinishesAHalfMigratedTable(): void
    {
        $connection = $this->connection();
        $expected = $this->schema();
        $connection->executeStatement(
            'ALTER TABLE `act_information_bar`
                ADD UNIQUE KEY `uniq.act_information_bar.sales_channel_id` (`sales_channel_id`)'
        );
        $connection->executeStatement(
            'ALTER TABLE `act_information_bar` DROP INDEX `idx.act_information_bar.schedule`'
        );

        (new Migration1787000000AddScheduleAndStylingColumns())->update($connection);

        self::assertSame($expected, $this->schema());
    }

    private function uninstall(bool $keepUserData): void
    {
        $plugin = static::getContainer()->get('kernel')->getBundle('ActInformationBar');
        self::assertInstanceOf(ActInformationBar::class, $plugin);

        $context = $this->createStub(UninstallContext::class);
        $context->method('keepUserData')->willReturn($keepUserData);
        $context->method('getContext')->willReturn(Context::createCLIContext());

        $plugin->uninstall($context);
    }

    private function runAllMigrations(): void
    {
        $files = glob(__DIR__ . '/../../src/Migration/Migration*.php');
        self::assertNotEmpty($files);
        sort($files);

        foreach ($files as $file) {
            $class = 'Act\\InformationBar\\Migration\\' . basename($file, '.php');
            $migration = new $class();
            self::assertInstanceOf(MigrationStep::class, $migration);
            $migration->update($this->connection());
        }
    }

    private function removeData(): void
    {
        $this->connection()->executeStatement('DELETE FROM `act_information_bar`');
        $this->connection()->executeStatement(
            'DELETE FROM `system_config` WHERE `configuration_key` LIKE \'ActInformationBar.%\''
        );
    }

    private function insertBar(string $name, string $textColor, string $message): void
    {
        $id = Uuid::randomBytes();
        $this->connection()->insert('act_information_bar', [
            'id' => $id,
            'name' => $name,
            'text_color' => $textColor,
            'created_at' => '2026-01-01 00:00:00.000',
        ]);
        $this->connection()->insert('act_information_bar_translation', [
            'act_information_bar_id' => $id,
            'language_id' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
            'message' => $message,
            'created_at' => '2026-01-01 00:00:00.000',
        ]);
    }

    private function writeConfig(string $key, string $value, ?string $salesChannelId = null): void
    {
        $this->connection()->insert('system_config', [
            'id' => Uuid::randomBytes(),
            'configuration_key' => 'ActInformationBar.' . $key,
            'configuration_value' => '{"_value": "' . $value . '"}',
            'sales_channel_id' => $salesChannelId,
            'created_at' => '2026-01-01 00:00:00.000',
        ]);
    }

    private function salesChannelId(): string
    {
        $id = $this->connection()->fetchOne('SELECT `id` FROM `sales_channel` LIMIT 1');
        self::assertIsString($id);

        return $id;
    }

    private function barCount(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM `act_information_bar`');
    }

    /**
     * @return array<string, mixed>
     */
    private function configValues(): array
    {
        return $this->connection()->fetchAllKeyValue(
            'SELECT `configuration_key`, `configuration_value` FROM `system_config`
             WHERE `configuration_key` LIKE \'ActInformationBar.%\''
        );
    }

    /**
     * @return list<mixed>
     */
    private function existingTables(): array
    {
        return $this->connection()->fetchFirstColumn(
            'SELECT `TABLE_NAME` FROM `information_schema`.`TABLES`
             WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` LIKE \'act\_information\_bar%\'
             ORDER BY `TABLE_NAME`'
        );
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function schema(): array
    {
        return [
            'columns' => $this->connection()->fetchAllAssociative(
                'SELECT `TABLE_NAME`, `COLUMN_NAME`, `COLUMN_TYPE`, `IS_NULLABLE` FROM `information_schema`.`COLUMNS`
                 WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` LIKE \'act\_information\_bar%\'
                 ORDER BY `TABLE_NAME`, `ORDINAL_POSITION`'
            ),
            'indexes' => $this->connection()->fetchAllAssociative(
                'SELECT `TABLE_NAME`, `INDEX_NAME`, `SEQ_IN_INDEX`, `COLUMN_NAME` FROM `information_schema`.`STATISTICS`
                 WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` LIKE \'act\_information\_bar%\'
                 ORDER BY `TABLE_NAME`, `INDEX_NAME`, `SEQ_IN_INDEX`'
            ),
        ];
    }

    private function connection(): Connection
    {
        $connection = static::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
