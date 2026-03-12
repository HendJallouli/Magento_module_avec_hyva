<?php

declare(strict_types=1);

namespace Terranimo\PetsFront\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class SeedDefaultRaces implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $tableName = $this->moduleDataSetup->getTable('terranimo_petmanager_race');

        $defaults = [
            ['label' => 'Labrador', 'type' => 'dog'],
            ['label' => 'Berger Australien', 'type' => 'dog'],
            ['label' => 'Bouledogue Francais', 'type' => 'dog'],
            ['label' => 'Siamois', 'type' => 'cat'],
            ['label' => 'Maine Coon', 'type' => 'cat'],
            ['label' => 'Persan', 'type' => 'cat'],
        ];

        $this->moduleDataSetup->startSetup();
        foreach ($defaults as $row) {
            $exists = (int)$connection->fetchOne(
                $connection->select()
                    ->from($tableName, ['entity_id'])
                    ->where('label = ?', $row['label'])
                    ->where('type = ?', $row['type'])
                    ->limit(1)
            );

            if ($exists > 0) {
                continue;
            }

            $connection->insert($tableName, [
                'label' => $row['label'],
                'type' => $row['type'],
                'is_active' => 1,
            ]);
        }
        $this->moduleDataSetup->endSetup();

        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
