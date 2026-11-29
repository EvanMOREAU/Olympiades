<?php

namespace App\Repository;

use App\Entity\Game;
use App\Enum\GameStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Game> */
class GameRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Game::class);
    }

    /**
     * Parties encore ouvertes aux inscriptions, les plus récentes d'abord.
     *
     * @return list<Game>
     */
    public function findJoinable(int $limit = 12): array
    {
        return $this->createQueryBuilder('g')
            ->andWhere('g.status IN (:open)')
            ->setParameter('open', [GameStatus::Lobby, GameStatus::Teams])
            ->orderBy('g.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Parties dont l'hôte n'a plus donné signe de vie : depuis $openCutoff pour celles qui n'ont pas démarré
     * (inscriptions, équipes), depuis $startedCutoff (plus tardif) pour celles qui ont démarré, afin qu'une
     * coupure ou une mise en veille du PC ne détruise pas une soirée en cours.
     *
     * @return list<Game>
     */
    public function findAbandoned(\DateTimeImmutable $openCutoff, \DateTimeImmutable $startedCutoff): array
    {
        return $this->createQueryBuilder('g')
            ->andWhere('(g.status IN (:open) AND g.lastSeenAt < :openCutoff) OR (g.status NOT IN (:open) AND g.lastSeenAt < :startedCutoff)')
            ->setParameter('open', [GameStatus::Lobby, GameStatus::Teams])
            ->setParameter('openCutoff', $openCutoff)
            ->setParameter('startedCutoff', $startedCutoff)
            ->getQuery()
            ->getResult();
    }

    /** Nombre de parties dont l'écran de jeu a donné signe de vie depuis $since (parties en train d'être jouées). */
    public function countActiveSince(\DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('g')
            ->select('COUNT(g.id)')
            ->andWhere('g.lastSeenAt >= :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findOneByCode(string $code): ?Game
    {
        return $this->findOneBy(['code' => strtoupper(trim($code))]);
    }
}
