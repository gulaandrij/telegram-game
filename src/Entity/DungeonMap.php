<?php

namespace App\Entity;

use App\Repository\DungeonMapRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DungeonMapRepository::class)]
#[ORM\Table(name: 'dungeon_maps')]
class DungeonMap
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    /** @var array<int, array<string, mixed>> */
    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::JSON, options: ['default' => '[]'])]
    public array $merchantStock = [];

    /** @var Collection<int, Tile> */
    #[ORM\OneToMany(targetEntity: Tile::class, mappedBy: 'map', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $tiles;

    /** @var Collection<int, Character> */
    #[ORM\OneToMany(targetEntity: Character::class, mappedBy: 'map', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $monsters;

    /** @var array<int, array<int, Tile>> */
    private array $tilesByXY = [];

    public function __construct(#[ORM\Column]
    public int $width, #[ORM\Column]
    public int $height, #[ORM\Column(options: ['default' => 1])]
    public int $level = 1)
    {
        $this->tiles = new ArrayCollection();
        $this->monsters = new ArrayCollection();
    }

    public function setTile(int $x, int $y, string $type, bool $visited = false, ?string $description = null): void
    {
        $tile = new Tile($x, $y, $type, $visited, $description);
        $tile->map = $this;

        $this->tiles->add($tile);
        $this->tilesByXY[$y][$x] = $tile;
    }

    public function getTile(int $x, int $y): ?Tile
    {
        if ($this->tilesByXY === []) {
            foreach ($this->tiles as $tile) {
                $this->tilesByXY[$tile->y][$tile->x] = $tile;
            }
        }

        return $this->tilesByXY[$y][$x] ?? null;
    }

    public function addMonster(Character $monster): void
    {
        $monster->map = $this;
        $this->monsters->add($monster);
    }

    /** @return Character[] */
    public function getMonsters(): array
    {
        return $this->monsters->filter(fn(Character $m): bool => $m->isAlive())->toArray();
    }

    public function getMonsterAt(int $x, int $y): ?Character
    {
        foreach ($this->getMonsters() as $monster) {
            if ($monster->x === $x && $monster->y === $y) {
                return $monster;
            }
        }

        return null;
    }

    public function isPassable(int $x, int $y): bool
    {
        $tile = $this->getTile($x, $y);
        if (!$tile || !$tile->isPassable()) {
            return false;
        }

        return !$this->getMonsterAt($x, $y);
    }
}
