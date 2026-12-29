<?php

namespace App\Integrations\Video;

/** Rooms where people see and hear each other. */
interface VideoRooms
{
    /**
     * What a browser needs to enter, or null when no video service is connected.
     *
     * @return array{url: string, token: string}|null
     */
    public function ticket(string $room, string $person, string $name, bool $isHost, int $minutes): ?array;

    public function mute(string $room, string $person, string $track): void;

    /** Sends everybody out. */
    public function close(string $room): void;

    public function canRecord(): bool;

    /** Returns the id of the recording at the service. */
    public function record(string $room, string $path): string;

    public function stopRecording(string $id): void;
}
