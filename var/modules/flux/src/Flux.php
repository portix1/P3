<?php
declare(strict_types=1);

namespace PortixModule\Flux;

/** Trouver le flux d'un site, l'ajouter, et le relire au fil des visites. */
final class Flux
{
    public const INTERVAL = 3600;
    private const HOLD = 900;
    /** Adresses habituelles, essayées quand la page n'annonce aucun flux : WordPress, Joomla, Drupal, SPIP, autres. */
    private const GUESSES = ['/feed/', '?format=feed&type=rss', '/rss.xml', '/spip.php?page=backend', '/feed.xml'];

    private static bool $scheduled = false;

    public function __construct(private readonly FluxRepository $repository, private readonly FluxClient $client = new FluxClient())
    {
    }

    /** Titre de la page et de la zone d'accueil : le nom du site quand il est seul. */
    public static function title(array $sources, \Portix\Support\Translator $translator): string
    {
        return count($sources) === 1 ? sprintf($translator->text('flux_title_one'), $sources[0]['name']) : $translator->text('flux_title');
    }

    /**
     * @return array{answer:array<string,mixed>,feed:array<string,mixed>,others:list<string>}
     */
    public function look(string $address): array
    {
        $deadline = microtime(true) + 20;
        $answer = $this->client->get($address);
        $feed = FluxParser::parse($answer['body'], $answer['url']);
        if ($feed !== null) {
            return self::found($answer, $feed, []);
        }
        $candidates = FluxParser::discover($answer['body'], $answer['url']);
        $announced = $candidates;
        foreach ($candidates === [] ? self::GUESSES : [] as $guess) {
            $candidates[] = FluxClient::absolute($guess, $answer['url']);
        }
        $empty = false;
        foreach ($candidates as $candidate) {
            $left = (int) floor($deadline - microtime(true));
            if ($left < 1) {
                break;
            }
            try {
                $answer = $this->client->get($candidate, '', '', min(6, $left));
                $feed = FluxParser::parse($answer['body'], $answer['url']);
                if ($feed !== null && $feed['items'] !== []) {
                    return self::found($answer, $feed, array_values(array_diff($announced, [$candidate, $answer['url']])));
                }
                $empty = $empty || $feed !== null;
            } catch (FluxException) {
                // Au suivant : une page annonce parfois un flux qui n'existe plus.
            }
        }
        throw new FluxException($empty ? 'flux_error_empty' : 'flux_error_none');
    }

    public function add(string $address, string $name): int
    {
        $found = $this->look($address);
        return $this->repository->add(
            $name !== '' ? $name : ($found['feed']['title'] ?: (string) parse_url($found['answer']['url'], PHP_URL_HOST)),
            $found['feed']['site_url'], $found['answer'], $found['feed']['items']
        );
    }

    public function refresh(array $source): bool
    {
        $id = (int) $source['id'];
        try {
            $answer = $this->client->get((string) $source['feed_url'], (string) $source['etag'], (string) $source['modified']);
            if ($answer['status'] === 304) {
                $this->repository->unchanged($id);
                return true;
            }
            $feed = FluxParser::parse($answer['body'], $answer['url']);
            if ($feed === null) {
                throw new FluxException('flux_error_none');
            }
            // Un flux soudain vide est presque toujours une panne : les dernières actualités lues restent.
            if ($feed['items'] === []) {
                throw new FluxException('flux_error_empty');
            }
            $this->repository->store($id, $answer, $feed['items']);
            return true;
        } catch (FluxException $error) {
            $this->repository->failed($id, $error->getMessage());
            return false;
        }
    }

    public function refreshDue(): void
    {
        $source = $this->repository->claimDue(time(), self::HOLD);
        if ($source !== null) {
            $this->refresh($source);
        }
    }

    /** Relit au plus un site, une fois la page envoyée au visiteur : pas de tâche planifiée, pas d'attente. */
    public function refreshLater(): void
    {
        if (self::$scheduled || PHP_SAPI === 'cli' || !$this->repository->hasDue(time())) {
            return;
        }
        self::$scheduled = true;
        register_shutdown_function(function (): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            ignore_user_abort(true);
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            } else {
                // Sans PHP-FPM, la page part au moins en entier avant la lecture.
                while (ob_get_level() > 0 && @ob_end_flush()) {
                }
                flush();
            }
            try {
                $this->refreshDue();
            } catch (\Throwable $error) {
                error_log('Module flux : ' . $error->getMessage());
            }
        });
    }

    private static function found(array $answer, array $feed, array $others): array
    {
        if ($feed['items'] === []) {
            throw new FluxException('flux_error_empty');
        }
        return ['answer' => $answer, 'feed' => $feed, 'others' => $others];
    }
}
