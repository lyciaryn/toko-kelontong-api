<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Membuat koleksi Postman dari berkas Swagger (storage/api-docs/api-docs.json),
 * supaya isi Postman selalu sama dengan dokumentasi Swagger.
 *
 * Alur: php artisan l5-swagger:generate, lalu php artisan dokumentasi:postman.
 */
class EksporPostman extends Command
{
    protected $signature = 'dokumentasi:postman
        {--sumber= : Berkas OpenAPI (default storage/api-docs/api-docs.json)}
        {--tujuan= : Folder hasil (default docs/postman)}';

    protected $description = 'Buat koleksi dan environment Postman dari dokumentasi Swagger';

    private array $spec = [];

    public function handle(): int
    {
        $sumber = $this->option('sumber') ?: storage_path('api-docs/api-docs.json');
        $tujuan = $this->option('tujuan') ?: base_path('docs/postman');

        if (! File::exists($sumber)) {
            $this->error("Berkas {$sumber} belum ada. Jalankan dulu: php artisan l5-swagger:generate");

            return self::FAILURE;
        }

        $this->spec = json_decode(File::get($sumber), true);
        File::ensureDirectoryExists($tujuan);

        $koleksi = $this->koleksi();
        File::put("{$tujuan}/toko-kelontong-api.postman_collection.json", $this->json($koleksi));
        File::put("{$tujuan}/toko-kelontong-lokal.postman_environment.json", $this->json($this->environment()));

        $jumlah = array_sum(array_map(fn ($folder) => count($folder['item']), $koleksi['item']));
        $this->info("Koleksi Postman dibuat: {$jumlah} request di ".count($koleksi['item'])." folder → {$tujuan}");

        return self::SUCCESS;
    }

    private function koleksi(): array
    {
        $folder = [];
        foreach ($this->spec['tags'] ?? [] as $tag) {
            $folder[$tag['name']] = ['name' => $tag['name'], 'description' => $tag['description'] ?? '', 'item' => []];
        }

        foreach ($this->spec['paths'] as $path => $operasi) {
            foreach ($operasi as $method => $op) {
                if (! in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    continue;
                }
                $tag = $op['tags'][0] ?? 'Lainnya';
                $folder[$tag] ??= ['name' => $tag, 'description' => '', 'item' => []];
                $folder[$tag]['item'][] = $this->request($path, $method, $op);
            }
        }

        return [
            'info' => [
                'name' => $this->spec['info']['title'] ?? 'API',
                'description' => ($this->spec['info']['description'] ?? '')
                    ."\n\nCara pakai: pilih environment \"Toko Kelontong - Lokal\", jalankan request Auth › Login. Token otomatis tersimpan ke variabel {{token}} dan dipakai semua request lain.",
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'auth' => $this->authBearer(),
            'item' => array_values(array_filter($folder, fn ($f) => $f['item'] !== [])),
        ];
    }

    private function request(string $path, string $method, array $op): array
    {
        $publik = ! isset($op['security']);
        $request = [
            'method' => strtoupper($method),
            'header' => [['key' => 'Accept', 'value' => 'application/json']],
            'url' => $this->url($path, $op['parameters'] ?? []),
            'description' => trim(($op['description'] ?? '').(! empty($op['deprecated']) ? "\n\n(Usang, jangan dipakai di kode baru.)" : '')),
        ];
        if ($publik) {
            $request['auth'] = ['type' => 'noauth'];
        }

        $body = $op['requestBody']['content'] ?? [];
        if (isset($body['application/json'])) {
            $request['header'][] = ['key' => 'Content-Type', 'value' => 'application/json'];
            $request['body'] = [
                'mode' => 'raw',
                'raw' => $this->json($this->contoh($body['application/json']['schema'] ?? [])),
                'options' => ['raw' => ['language' => 'json']],
            ];
        } elseif (isset($body['multipart/form-data'])) {
            $form = [];
            foreach ($this->skema($body['multipart/form-data']['schema'])['properties'] ?? [] as $nama => $prop) {
                $form[] = ($prop['format'] ?? null) === 'binary'
                    ? ['key' => $nama, 'type' => 'file', 'src' => [], 'description' => $prop['description'] ?? '']
                    : ['key' => $nama, 'type' => 'text', 'value' => (string) ($prop['example'] ?? '')];
            }
            $request['body'] = ['mode' => 'formdata', 'formdata' => $form];
        }

        $item = [
            'name' => $op['summary'] ?? strtoupper($method).' '.$path,
            'request' => $request,
            'response' => $this->contohRespons($op['responses'] ?? [], $request),
        ];

        // Login dan registrasi menyimpan token ke environment supaya request lain langsung bisa dipakai.
        if (in_array($path, ['/api/auth/login', '/api/auth/register'], true)) {
            $item['event'] = [[
                'listen' => 'test',
                'script' => ['type' => 'text/javascript', 'exec' => [
                    'if (pm.response.code === 200 || pm.response.code === 201) {',
                    '    const data = pm.response.json().data;',
                    "    pm.environment.set('token', data.token);",
                    "    pm.environment.set('peran', data.pengguna.peran);",
                    "    console.log('Token tersimpan untuk ' + data.pengguna.email);",
                    '}',
                ]],
            ]];
        }

        return $item;
    }

    private function url(string $path, array $parameter): array
    {
        $variabel = [];
        $query = [];
        foreach ($parameter as $p) {
            $p = $this->skema($p);
            $contoh = $p['example'] ?? $p['schema']['example'] ?? $p['schema']['default'] ?? null;
            if ($p['in'] === 'path') {
                $variabel[] = ['key' => $p['name'], 'value' => (string) ($contoh ?? 1), 'description' => $p['description'] ?? ''];
            } elseif ($p['in'] === 'query') {
                $query[] = [
                    'key' => $p['name'],
                    'value' => is_bool($contoh) ? var_export($contoh, true) : (string) ($contoh ?? ''),
                    'description' => trim(($p['description'] ?? '').(isset($p['schema']['enum']) ? ' Pilihan: '.implode(', ', $p['schema']['enum']) : '')),
                    // Parameter opsional dimatikan dulu; centang di Postman kalau mau dipakai.
                    'disabled' => empty($p['required']),
                ];
            }
        }

        $pathPostman = preg_replace('/\{([^}]+)\}/', ':$1', $path);
        $url = [
            'raw' => '{{base_url}}'.$pathPostman,
            'host' => ['{{base_url}}'],
            'path' => array_values(array_filter(explode('/', $pathPostman))),
        ];
        if ($query) {
            $aktif = array_filter($query, fn ($q) => ! $q['disabled']);
            $url['raw'] .= $aktif ? '?'.http_build_query(array_column($aktif, 'value', 'key')) : '';
            $url['query'] = $query;
        }
        if ($variabel) {
            $url['variable'] = $variabel;
        }

        return $url;
    }

    private function contohRespons(array $responses, array $request): array
    {
        $hasil = [];
        foreach ($responses as $kode => $r) {
            $r = $this->skema($r);
            $json = $r['content']['application/json']['schema'] ?? null;
            if ($json === null) {
                continue;
            }
            $hasil[] = [
                'name' => "{$kode} · ".($r['description'] ?? ''),
                'originalRequest' => ['method' => $request['method'], 'header' => $request['header'], 'url' => $request['url']],
                'status' => $r['description'] ?? '',
                'code' => (int) $kode,
                '_postman_previewlanguage' => 'json',
                'header' => [['key' => 'Content-Type', 'value' => 'application/json']],
                'body' => $this->json($this->contoh($json)),
            ];
        }

        return $hasil;
    }

    /** Susun contoh nilai dari skema OpenAPI (memakai "example" bila ada). */
    private function contoh(array $skema, int $dalam = 0): mixed
    {
        $skema = $this->skema($skema);
        if ($dalam > 8) {
            return null;
        }
        if (array_key_exists('example', $skema)) {
            return $skema['example'];
        }
        if (isset($skema['allOf'])) {
            $gabung = [];
            foreach ($skema['allOf'] as $bagian) {
                $nilai = $this->contoh($bagian, $dalam + 1);
                $gabung = is_array($nilai) ? array_merge($gabung, $nilai) : $gabung;
            }

            return $gabung;
        }
        if (($skema['format'] ?? null) === 'uuid') {
            return '{{$guid}}';
        }

        return match ($skema['type'] ?? (isset($skema['properties']) ? 'object' : null)) {
            'object' => (object) array_map(fn ($p) => $this->contoh($p, $dalam + 1), $skema['properties'] ?? []),
            'array' => [$this->contoh($skema['items'] ?? [], $dalam + 1)],
            'integer' => $skema['default'] ?? 1,
            'number' => $skema['default'] ?? 0,
            'boolean' => $skema['default'] ?? false,
            'string' => $skema['default'] ?? $skema['enum'][0] ?? match ($skema['format'] ?? null) {
                'date' => '2026-12-05',
                'date-time' => '2026-12-05T09:15:00+07:00',
                default => '',
            },
            default => null,
        };
    }

    /** Ikuti $ref seperti "#/components/schemas/Produk" ke isi aslinya. */
    private function skema(array $node): array
    {
        while (isset($node['$ref'])) {
            $bagian = explode('/', ltrim($node['$ref'], '#/'));
            $node = array_reduce($bagian, fn ($isi, $kunci) => $isi[$kunci] ?? [], $this->spec);
        }

        return $node;
    }

    private function environment(): array
    {
        return [
            'name' => 'Toko Kelontong - Lokal',
            'values' => [
                ['key' => 'base_url', 'value' => 'http://localhost:8000', 'type' => 'default', 'enabled' => true],
                ['key' => 'token', 'value' => '', 'type' => 'secret', 'enabled' => true],
                ['key' => 'peran', 'value' => '', 'type' => 'default', 'enabled' => true],
            ],
            '_postman_variable_scope' => 'environment',
        ];
    }

    private function authBearer(): array
    {
        return ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{token}}', 'type' => 'string']]];
    }

    private function json(mixed $isi): string
    {
        return json_encode($isi, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    }
}
