<?php

namespace App\Support\Branding;

/** Thin DNS wrapper so domain verification can be faked in tests. */
class DnsLookup
{
    /** @return list<string> */
    public function txt(string $name): array
    {
        return array_values(array_map(fn ($r) => (string) ($r['txt'] ?? implode('', $r['entries'] ?? [])), @dns_get_record($name, DNS_TXT) ?: []));
    }

    /** @return list<string> lower-case targets without trailing dot */
    public function cname(string $name): array
    {
        return array_values(array_map(fn ($r) => rtrim(strtolower((string) $r['target']), '.'), @dns_get_record($name, DNS_CNAME) ?: []));
    }

    /** @return list<string> */
    public function a(string $name): array
    {
        return array_values(array_map(fn ($r) => (string) $r['ip'], @dns_get_record($name, DNS_A) ?: []));
    }
}
