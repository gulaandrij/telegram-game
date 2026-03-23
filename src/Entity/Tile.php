<?php

namespace App\Entity;

use App\Repository\TileRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TileRepository::class)]
#[ORM\Table(name: 'tiles')]
class Tile
{
    public const TYPE_EMPTY = '.';

    public const TYPE_WALL = '#';

    public const TYPE_ENTRANCE = 'E';

    public const TYPE_EXIT = 'X';

    public const TYPE_TREASURE = 'T';

    public const TYPE_MERCHANT = 'M';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: DungeonMap::class, inversedBy: 'tiles')]
    #[ORM\JoinColumn(name: 'dungeon_map_id', referencedColumnName: 'id', nullable: false)]
    public DungeonMap $map;

    public function __construct(
        #[ORM\Column]
        public int $x,
        #[ORM\Column]
        public int $y,
        #[ORM\Column(length: 1)]
        public string $type = self::TYPE_EMPTY,
        #[ORM\Column(options: ['default' => false])]
        public bool $visited = false,
        #[ORM\Column(type: \Doctrine\DBAL\Types\Types::TEXT, nullable: true)]
        public ?string $description = null
    )
    {
    }

    public function isPassable(): bool
    {
        return $this->type !== self::TYPE_WALL;
    }
}
