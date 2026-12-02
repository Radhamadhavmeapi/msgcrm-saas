<?php

namespace App\Support\Admin;

/** The deployed commit and when it went live (read from the app checkout; no shell). */
class DeployInfo
{
    /** @return array{commit: ?string, deployed_at: ?string, by: ?string, version: string} */
    public static function read(): array
    {
        $marker = storage_path('app/deploy.json');
        $data = is_file($marker) ? (json_decode((string) @file_get_contents($marker), true) ?: []) : [];

        $commit = $data['commit'] ?? self::gitHead();
        $at = $data['at'] ?? (is_file(public_path('build/manifest.json')) ? date(DATE_ATOM, (int) filemtime(public_path('build/manifest.json'))) : null);

        return ['commit' => $commit ? substr($commit, 0, 7) : null, 'deployed_at' => $at, 'by' => $data['by'] ?? null, 'version' => config('msgsaas.version', '1.0')];
    }

    private static function gitHead(): ?string
    {
        $head = @file_get_contents(base_path('.git/HEAD'));
        if (! $head) {
            return null;
        }
        $head = trim($head);
        if (str_starts_with($head, 'ref: ')) {
            $ref = substr($head, 5);
            $sha = @file_get_contents(base_path('.git/'.$ref));
            if (! $sha && is_file(base_path('.git/packed-refs'))) {
                preg_match('/^([0-9a-f]{40}) '.preg_quote($ref, '/').'$/m', (string) file_get_contents(base_path('.git/packed-refs')), $m);
                $sha = $m[1] ?? null;
            }

            return $sha ? trim($sha) : null;
        }

        return $head;
    }
}
