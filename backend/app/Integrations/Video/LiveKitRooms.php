<?php

namespace App\Integrations\Video;

use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** @see https://docs.livekit.io/reference/other/roomservice-api */
class LiveKitRooms implements VideoRooms
{
    public function ticket(string $room, string $person, string $name, bool $isHost, int $minutes): ?array
    {
        return [
            'url' => config('services.livekit.url'),
            'token' => $this->token([
                'sub' => $person,
                'name' => $name,
                'video' => [
                    'room' => $room, 'roomJoin' => true, 'canSubscribe' => true, 'canPublishData' => true, 'canPublish' => true,
                    'canPublishSources' => $isHost ? ['camera', 'microphone', 'screen_share', 'screen_share_audio'] : ['camera', 'microphone'],
                ],
            ], $minutes * 60),
        ];
    }

    public function mute(string $room, string $person, string $track): void
    {
        $this->call('RoomService/MutePublishedTrack', ['room' => $room, 'identity' => $person, 'track_sid' => $track, 'muted' => true], ['room' => $room, 'roomAdmin' => true]);
    }

    public function close(string $room): void
    {
        $this->call('RoomService/DeleteRoom', ['room' => $room], ['roomCreate' => true]);
    }

    public function canRecord(): bool
    {
        return app(VideoFiles::class)->isReady();
    }

    public function record(string $room, string $path): string
    {
        $store = config('services.recordings');

        return $this->call('Egress/StartRoomCompositeEgress', [
            'room_name' => $room, 'layout' => 'speaker', 'preset' => 'H264_720P_30',
            'file_outputs' => [[
                'file_type' => 'MP4', 'filepath' => $path,
                's3' => [
                    'access_key' => $store['key'], 'secret' => $store['secret'], 'region' => $store['region'], 'endpoint' => $store['url'],
                    'bucket' => $store['bucket'], 'force_path_style' => true,
                ],
            ]],
        ], ['roomRecord' => true])->json('egress_id');
    }

    public function stopRecording(string $id): void
    {
        $this->call('Egress/StopEgress', ['egress_id' => $id], ['roomRecord' => true]);
    }

    /** True when the service signed this message with our secret. */
    public static function isGenuine(Request $request): bool
    {
        [$head, $body, $signature] = [...explode('.', (string) $request->header('Authorization')), '', '', ''];
        $claims = json_decode(self::decode($body), true);

        return config('services.livekit.secret') !== null
            && hash_equals(self::sign("{$head}.{$body}"), $signature)
            && ($claims['iss'] ?? null) === config('services.livekit.key') && ($claims['exp'] ?? 0) > now()->timestamp
            && hash_equals(base64_encode(hash('sha256', $request->getContent(), true)), (string) ($claims['sha256'] ?? ''));
    }

    /** @param array<string, mixed> $claims */
    public static function token(array $claims, int $seconds): string
    {
        $parts = array_map(
            fn (array $part): string => self::encode(json_encode($part, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
            [['alg' => 'HS256', 'typ' => 'JWT'], ['iss' => config('services.livekit.key'), 'nbf' => now()->timestamp - 10, 'exp' => now()->timestamp + $seconds, ...$claims]],
        );
        $text = implode('.', $parts);

        return "{$text}.".self::sign($text);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $may
     */
    private function call(string $method, array $data, array $may): Response
    {
        $url = Str::replaceStart('ws', 'http', rtrim(config('services.livekit.url'), '/'));

        return Http::withToken($this->token(['video' => $may], 60))->timeout(10)->post("{$url}/twirp/livekit.{$method}", $data)->throw();
    }

    private static function sign(string $text): string
    {
        return self::encode(hash_hmac('sha256', $text, (string) config('services.livekit.secret'), true));
    }

    private static function encode(string $text): string
    {
        return rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
    }

    private static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'));
    }
}
