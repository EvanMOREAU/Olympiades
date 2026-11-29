<?php

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Base des tests qui touchent à la base : schéma SQLite (env test) recréé à chaque test. */
abstract class DatabaseTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        SchemaResetter::reset($this->em);
    }

    protected function tearDown(): void
    {
        $this->em->close();
        parent::tearDown();
    }
}
