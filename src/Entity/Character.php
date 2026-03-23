<?php

namespace App\Entity;

use App\Repository\CharacterRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CharacterRepository::class)]
#[ORM\Table(name: 'characters')]
class Character
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: DungeonMap::class, inversedBy: 'monsters')]
    #[ORM\JoinColumn(name: 'dungeon_map_id', referencedColumnName: 'id', nullable: true)]
    public ?DungeonMap $map = null;

    /**
     * @param string $name
     * @param int $hp
     * @param int $maxHp
     * @param int $attack
     * @param int $defense
     * @param string $symbol
     * @param int $x
     * @param int $y
     * @param array<int, array<string, mixed>> $lootPool
     * @param array<int, array<string, mixed>> $inventory
     * @param int $gold
     * @param int $mana
     * @param int $maxMana
     * @param string|null $type
     * @param int $level
     * @param int $exp
     */
    public function __construct(
        #[ORM\Column(length: 255)]
        public string $name,
        #[ORM\Column]
        public int $hp,
        #[ORM\Column]
        public int $maxHp,
        #[ORM\Column]
        public int $attack,
        #[ORM\Column]
        public int $defense,
        #[ORM\Column(length: 1)]
        public string $symbol,
        #[ORM\Column]
        public int $x = 0,
        #[ORM\Column]
        public int $y = 0,
        #[ORM\Column(type: \Doctrine\DBAL\Types\Types::JSON, options: ['default' => '[]'])]
        public array $lootPool = [],
        #[ORM\Column(type: \Doctrine\DBAL\Types\Types::JSON, options: ['default' => '[]'])]
        public array $inventory = [],
        #[ORM\Column(options: ['default' => 0])]
        public int $gold = 0,
        #[ORM\Column(options: ['default' => 0])]
        public int $mana = 0,
        #[ORM\Column(options: ['default' => 0])]
        public int $maxMana = 0,
        #[ORM\Column(length: 255, nullable: true)]
        public ?string $type = null,
        #[ORM\Column(options: ['default' => 1])]
        public int $level = 1,
        #[ORM\Column(options: ['default' => 0])]
        public int $exp = 0
    )
    {
    }

    public function isAlive(): bool
    {
        return $this->hp > 0;
    }

    public function getEffectiveAttack(): int
    {
        $bonus = 0;
        foreach ($this->inventory as $item) {
            if (($item['equipped'] ?? false) && isset($item['stats']['attack'])) {
                $bonus += $item['stats']['attack'];
            }
        }

        return $this->attack + $bonus;
    }

    public function getEffectiveDefense(): int
    {
        $bonus = 0;
        foreach ($this->inventory as $item) {
            if (($item['equipped'] ?? false) && isset($item['stats']['defense'])) {
                $bonus += $item['stats']['defense'];
            }
        }

        return $this->defense + $bonus;
    }

    public function getEffectiveMaxMana(): int
    {
        $bonus = 0;
        foreach ($this->inventory as $item) {
            if (($item['equipped'] ?? false) && isset($item['stats']['mana'])) {
                $bonus += $item['stats']['mana'];
            }
        }

        return $this->maxMana + $bonus;
    }

    public function takeDamage(int $damage): void
    {
        $actualDamage = max(0, $damage - $this->getEffectiveDefense());
        $this->hp = max(0, $this->hp - $actualDamage);
    }
}
