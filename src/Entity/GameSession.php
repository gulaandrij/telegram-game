<?php

namespace App\Entity;

use App\Repository\GameSessionRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GameSessionRepository::class)]
#[ORM\Table(name: 'game_sessions')]
class GameSession
{
    /**
     * @param string $id
     * @param Character $hero
     * @param DungeonMap $map
     * @param array<int, string> $log
     * @param bool $isFinished
     * @param bool $isWon
     * @param string|null $username
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 255)]
        public string $id,
        #[ORM\OneToOne(targetEntity: Character::class, cascade: ['persist', 'remove'])]
        #[ORM\JoinColumn(name: 'hero_id', referencedColumnName: 'id', nullable: false)]
        public Character $hero,
        #[ORM\OneToOne(targetEntity: DungeonMap::class, cascade: ['persist', 'remove'])]
        #[ORM\JoinColumn(name: 'map_id', referencedColumnName: 'id', nullable: false)]
        public DungeonMap $map,
        #[ORM\Column(type: \Doctrine\DBAL\Types\Types::JSON)]
        public array $log = [],
        #[ORM\Column]
        public bool $isFinished = false,
        #[ORM\Column]
        public bool $isWon = false,
        #[ORM\Column(length: 255, nullable: true)]
        public ?string $username = null
    )
    {
    }

    public function addLog(string $message): void
    {
        $timestamp = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $this->log[] = sprintf("[%s] %s", $timestamp, $message);
    }
}
