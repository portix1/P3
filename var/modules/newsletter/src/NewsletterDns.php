<?php
declare(strict_types=1);

namespace PortixModule\Newsletter;

/** SPF et DMARC publiés pour le domaine d'expédition. Une lecture impossible n'est jamais une absence. */
final class NewsletterDns
{
    /** @param (callable(string): (array|false))|null $lookup */
    public function __construct(private $lookup = null)
    {
    }

    /** @return 'found'|'missing'|'unknown' */
    public function spf(string $domain): string
    {
        return $this->record($domain, 'v=spf1');
    }

    /** DMARC du domaine, ou de son domaine parent. @return 'found'|'missing'|'unknown' */
    public function dmarc(string $domain): string
    {
        $found = $this->record('_dmarc.' . $domain, 'v=dmarc1');
        $parts = explode('.', $domain);
        return $found === 'missing' && count($parts) > 2 ? $this->record('_dmarc.' . implode('.', array_slice($parts, -2)), 'v=dmarc1') : $found;
    }

    private function record(string $name, string $start): string
    {
        $records = $this->lookup !== null ? ($this->lookup)($name)
            : (function_exists('dns_get_record') ? @dns_get_record($name, DNS_TXT) : false);
        if (!is_array($records)) {
            return 'unknown';
        }
        foreach ($records as $record) {
            if (str_starts_with(strtolower((string) ($record['txt'] ?? '')), $start)) {
                return 'found';
            }
        }
        return 'missing';
    }
}
