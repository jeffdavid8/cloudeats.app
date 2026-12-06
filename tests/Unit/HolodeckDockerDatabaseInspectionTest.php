<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/DockerDatabaseInspection.php';

final class HolodeckDockerDatabaseInspectionTest extends TestCase
{
    /**
     * @dataProvider invalidProjects
     */
    public function testRejectsInvalidProjectBeforeContactingDocker(string $project): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Holodeck project identity.');
        DockerDatabaseInspection::verify($project);
    }

    public static function invalidProjects(): array
    {
        return [
            ['../shared'],
            ['holodeck-'],
            ['holodeck-test --help'],
            ['holodeck-' . str_repeat('a', 49)],
        ];
    }
}
