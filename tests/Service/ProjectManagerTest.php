<?php

namespace App\Tests\Service;

use App\Entity\Project;
use App\Entity\User;
use App\Service\ProjectManager;
use PHPUnit\Framework\TestCase;

class ProjectManagerTest extends TestCase
{
    public function testValidProject(): void
    {
        $project = $this->createValidProject();
        $project->setIsPublished(true);
        $project->setDeliverables('Backlog, planning, rapport final');

        $manager = new ProjectManager();

        $this->assertTrue($manager->validate($project));
    }

    public function testProjectWithoutTitle(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $project = $this->createValidProject();
        $project->setTitle('   ');

        $manager = new ProjectManager();
        $manager->validate($project);
    }

    public function testProjectWithoutCreator(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $project = $this->createValidProject();
        $project->setCreatedBy(null);

        $manager = new ProjectManager();
        $manager->validate($project);
    }

    public function testPublishedProjectWithoutDeliverables(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $project = $this->createValidProject();
        $project->setIsPublished(true);
        $project->setDeliverables(' ');

        $manager = new ProjectManager();
        $manager->validate($project);
    }

    public function testProjectWithPastDeadline(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $project = $this->createValidProject();
        $project->setDeadline(new \DateTimeImmutable('-1 day'));

        $manager = new ProjectManager();
        $manager->validate($project);
    }

    private function createValidProject(): Project
    {
        $owner = new User();
        $owner->setEmail('owner@example.com');
        $owner->setPassword('secret123');

        $project = new Project();
        $project->setTitle('Projet Kanban');
        $project->setDescription('Gestion projet agile');
        $project->setCreatedBy($owner);
        $project->setDeadline(new \DateTimeImmutable('+7 days'));
        $project->setIsPublished(false);

        return $project;
    }
}
