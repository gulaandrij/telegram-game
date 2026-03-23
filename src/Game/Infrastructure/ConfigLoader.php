<?php

namespace App\Game\Infrastructure;

use Symfony\Component\Yaml\Yaml;

class ConfigLoader
{
    /** @var array<string, array<string, mixed>> */
    private array $heroes;

    /** @var array<string, array<string, mixed>> */
    private readonly array $monsters;

    /** @var array<string, array<string, mixed>> */
    private array $items;

    /** @var array<string, mixed> */
    private readonly array $rooms;

    public function __construct(string $projectDir)
    {
        $this->heroes = Yaml::parseFile($projectDir . '/config/game/heroes.yaml')['heroes'];
        $this->monsters = Yaml::parseFile($projectDir . '/config/game/monsters.yaml')['monsters'];
        $this->items = Yaml::parseFile($projectDir . '/config/game/items.yaml')['items'];
        $this->rooms = Yaml::parseFile($projectDir . '/config/game/rooms.yaml')['rooms'];
    }

    /** @return array<string, mixed>|null */
    public function getHeroConfig(string $type): ?array
    {
        return $this->heroes[$type] ?? null;
    }

    /** @return array<string, array<string, mixed>> */
    public function getMonsterConfigs(): array
    {
        return $this->monsters;
    }

    /** @return array<string, mixed>|null */
    public function getItemConfig(string $id): ?array
    {
        return $this->items[$id] ?? null;
    }

    /** @return array<string, array<string, mixed>> */
    public function getItemConfigs(): array
    {
        return $this->items;
    }

    /** @return array<string, mixed> */
    public function getRoomConfigs(): array
    {
        return $this->rooms;
    }
}
