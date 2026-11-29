<?php

namespace App\EventListener;

use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Round;
use App\Entity\RoundEvent;
use App\Entity\RoundParticipant;
use App\Entity\Team;
use App\Entity\TeamNameVote;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Incrémente le « numéro de version » d'une partie dès que quelque chose de visible change.
 * Les écrans interrogent ce numéro toutes les demi-secondes et ne rechargent leur contenu que s'il a bougé :
 * les mises à jour arrivent presque instantanément sans surcharger le serveur.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class GameVersionBumper
{
    /** Champs de Game dont la modification n'a aucun effet visible. */
    private const SILENT_GAME_FIELDS = ['lastSeenAt', 'version'];

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        /** @var array<int, Game> $games */
        $games = [];
        $collect = static function (object $entity, bool $update) use ($uow, &$games): void {
            $game = match (true) {
                $entity instanceof Game => $update && [] !== array_diff(array_keys($uow->getEntityChangeSet($entity)), self::SILENT_GAME_FIELDS) ? $entity : null,
                $entity instanceof Player, $entity instanceof Team, $entity instanceof Round => $entity->getGame(),
                $entity instanceof RoundParticipant, $entity instanceof RoundEvent => $entity->getRound()->getGame(),
                $entity instanceof TeamNameVote => $entity->getPlayer()->getGame(),
                default => null,
            };
            if (null !== $game && !$uow->isScheduledForDelete($game) && !$uow->isScheduledForInsert($game)) {
                $games[spl_object_id($game)] = $game;
            }
        };

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $collect($entity, false);
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $collect($entity, true);
        }
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            $collect($entity, false);
        }

        $meta = $em->getClassMetadata(Game::class);
        foreach ($games as $game) {
            $game->bumpVersion();
            $uow->recomputeSingleEntityChangeSet($meta, $game);
        }
    }
}