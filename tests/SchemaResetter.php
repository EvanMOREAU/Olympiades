<?php

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/** Recrée un schéma SQLite vierge (base de l'environnement test). */
final class SchemaResetter
{
    public static function reset(EntityManagerInterface $em): void
    {
        $em->getConfiguration()->setUseSchemaEditorApi(true);
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function __construct()
    {
    }
}
