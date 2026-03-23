<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
class User
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 255, unique: true)]
        public string $username,
        #[ORM\Column(options: ['default' => 0])]
        public int $gold = 0,
        #[ORM\Column(length: 255, nullable: true)]
        public ?string $telegramChatId = null
    )
    {
    }
}
