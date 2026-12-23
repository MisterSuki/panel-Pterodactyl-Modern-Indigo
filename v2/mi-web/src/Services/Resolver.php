<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Looks names up in the DNS. It asks public resolvers over HTTPS (in 3 seconds at most): the resolver of the machine
 * can wait a long time on a name that does not exist yet and keeps old answers, so a record just made would not be
 * seen. When they say "nothing", the name servers of the zone have the last word.
 */
class Resolver
{
    private const array RESOLVERS = ['https://cloudflare-dns.com/dns-query', 'https://dns.google/resolve'];

    private const int AUTHORITATIVE_TIMEOUT = 2;

    /**
     * The IP addresses a name leads to (following CNAMEs), IPv4 and IPv6.
     *
     * @return list<string>
     */
    public function addressesOf(string $hostname): array
    {
        foreach (self::RESOLVERS as $resolver) {
            try {
                $responses = Http::pool(fn (Pool $pool) => [
                    $pool->as('A')->withHeaders(['Accept' => 'application/dns-json'])->connectTimeout(2)->timeout(3)->get($resolver, ['name' => $hostname, 'type' => 'A']),
                    $pool->as('AAAA')->withHeaders(['Accept' => 'application/dns-json'])->connectTimeout(2)->timeout(3)->get($resolver, ['name' => $hostname, 'type' => 'AAAA']),
                ]);
            } catch (Throwable) {
                continue;
            }

            $ips = [];
            $servers = [];
            $answered = false;
            foreach ($responses as $response) {
                if (! $response instanceof Response || ! $response->successful()) {
                    continue;
                }
                $answered = true;
                // The answer holds the CNAME chain and the final addresses: type 1 is A, type 28 is AAAA.
                foreach ((array) $response->json('Answer', []) as $answer) {
                    if (in_array((int) ($answer['type'] ?? 0), [1, 28], true) && filter_var($answer['data'] ?? '', FILTER_VALIDATE_IP)) {
                        $ips[] = (string) $answer['data'];
                    }
                }
                // With no address, the answer names the main name server of the zone (type 6, the first word).
                foreach ((array) $response->json('Authority', []) as $authority) {
                    if ((int) ($authority['type'] ?? 0) === 6) {
                        $servers[] = (string) strtok((string) ($authority['data'] ?? ''), ' ');
                    }
                }
            }
            if ($answered) {
                if ($ips === [] && $servers !== []) {
                    return $this->authoritative($hostname, array_values(array_unique($servers))) ?? [];
                }

                return array_values(array_unique($ips));
            }
        }

        // No public resolver could be reached: the resolver of the machine, as a last resort.
        $found = @gethostbynamel($hostname);

        return $found === false ? [] : $found;
    }

    /**
     * The values of the records of a type (MX, TXT or A); null when no resolver answered.
     *
     * @return list<string>|null
     */
    public function lookup(string $name, string $type): ?array
    {
        $code = ['MX' => 15, 'TXT' => 16, 'A' => 1][$type] ?? 0;
        foreach (self::RESOLVERS as $resolver) {
            try {
                $response = Http::withHeaders(['Accept' => 'application/dns-json'])->connectTimeout(2)->timeout(4)->get($resolver, ['name' => $name, 'type' => $type]);
            } catch (Throwable) {
                continue;
            }
            if (! $response->successful() || ! is_array($response->json())) {
                continue;
            }
            $out = [];
            foreach ((array) $response->json('Answer', []) as $answer) {
                if ((int) ($answer['type'] ?? 0) !== $code) {
                    continue;
                }
                $data = (string) ($answer['data'] ?? '');
                if ($type === 'TXT') {
                    // A long TXT record comes in several quoted pieces.
                    preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $data, $parts);
                    $data = $parts[1] !== [] ? implode('', array_map('stripslashes', $parts[1])) : $data;
                }
                $out[] = mb_trim($data);
            }

            return $out;
        }

        return null;
    }

    /**
     * Asks the name servers of the zone themselves (UDP, port 53) for the A records of a name.
     *
     * @param  list<string>  $servers
     * @return list<string>|null
     */
    public function authoritative(string $hostname, array $servers): ?array
    {
        foreach (array_slice($servers, 0, 3) as $server) {
            $ip = gethostbyname(mb_rtrim($server, '.'));
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                continue;
            }
            $answer = $this->ask($ip, $hostname);
            if ($answer !== null) {
                return $this->parse($answer);
            }
        }

        return null;
    }

    private function ask(string $ip, string $hostname): ?string
    {
        $socket = @stream_socket_client("udp://{$ip}:53", $errno, $error, self::AUTHORITATIVE_TIMEOUT);
        if ($socket === false) {
            return null;
        }
        stream_set_timeout($socket, self::AUTHORITATIVE_TIMEOUT);

        $id = random_int(1, 65535);
        $question = pack('nnnnnn', $id, 0, 1, 0, 0, 0);
        foreach (explode('.', $hostname) as $label) {
            $question .= chr(strlen($label)).$label;
        }
        $question .= "\0".pack('nn', 1, 1);

        try {
            @fwrite($socket, $question);
            $answer = @fread($socket, 1500);
        } finally {
            fclose($socket);
        }

        return is_string($answer) && strlen($answer) >= 12 && unpack('n', $answer)[1] === $id ? $answer : null;
    }

    /** @return list<string> */
    public function parse(string $data): array
    {
        $answers = unpack('n', substr($data, 6, 2))[1];
        $questions = unpack('n', substr($data, 4, 2))[1];
        $offset = 12;
        for ($i = 0; $i < $questions; $i++) {
            $offset = $this->skipName($data, $offset) + 4;
        }

        $ips = [];
        for ($i = 0; $i < $answers && $offset < strlen($data); $i++) {
            $offset = $this->skipName($data, $offset);
            if ($offset + 10 > strlen($data)) {
                break;
            }
            $record = unpack('ntype/nclass/Nttl/nlength', substr($data, $offset, 10));
            $offset += 10;
            if ($record['type'] === 1 && $record['length'] === 4) {
                $ips[] = implode('.', array_map('ord', str_split(substr($data, $offset, 4))));
            }
            $offset += $record['length'];
        }

        return $ips;
    }

    private function skipName(string $data, int $offset): int
    {
        $length = strlen($data);
        while ($offset < $length) {
            $byte = ord($data[$offset]);
            if ($byte === 0) {
                return $offset + 1;
            }
            if (($byte & 0xC0) === 0xC0) {
                return $offset + 2;
            }
            $offset += $byte + 1;
        }

        return $offset;
    }
}
