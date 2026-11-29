<?php
declare(strict_types=1);

namespace PortixModule\Articles;

/**
 * Builds the "author · published · updated" line shown under an article title.
 * Dates are formatted without the intl extension, which shared hosts may lack.
 */
final class ArticleByline
{
    private const MONTHS = [
        'fr' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    ];

    /**
     * @param array<string,mixed> $article
     * @param array{show_author:bool,show_published:bool,show_updated:bool} $settings
     * @return array{visible:string,author:string,published:string,published_iso:string,updated:string,updated_iso:string}
     */
    public static function build(array $article, array $settings, string $fallbackAuthor, string $language): array
    {
        $author = $settings['show_author'] ? trim((string) ($article['author_name'] ?? '')) : '';
        if ($settings['show_author'] && $author === '') {
            $author = trim($fallbackAuthor);
        }
        $publishedDay = self::day((string) ($article['published_at'] ?? ''));
        $updatedDay = self::day((string) ($article['content_updated_at'] ?? ''));
        // An update the same day as (or before) publication says nothing new to the reader.
        if ($updatedDay !== '' && ($publishedDay === '' || $updatedDay <= $publishedDay)) {
            $updatedDay = '';
        }
        $published = $settings['show_published'] ? $publishedDay : '';
        $updated = $settings['show_updated'] ? $updatedDay : '';
        return [
            'visible' => ($author !== '' || $published !== '' || $updated !== '') ? '1' : '0',
            'author' => $author,
            'published' => $published === '' ? '' : self::format($published, $language),
            'published_iso' => $published,
            'updated' => $updated === '' ? '' : self::format($updated, $language),
            'updated_iso' => $updated,
        ];
    }

    /** Date the reader should see as "modified": the signalled update, else publication. */
    public static function modifiedForReaders(array $article): string
    {
        $updated = self::day((string) ($article['content_updated_at'] ?? ''));
        return $updated !== '' ? (string) $article['content_updated_at'] : (string) ($article['published_at'] ?? '');
    }

    private static function day(string $value): string
    {
        return preg_match('/^(\d{4}-\d{2}-\d{2})/', trim($value), $match) === 1 ? $match[1] : '';
    }

    public static function format(string $day, string $language): string
    {
        [$year, $month, $date] = array_map('intval', explode('-', $day));
        $months = self::MONTHS[$language] ?? self::MONTHS['fr'];
        $name = $months[max(1, min(12, $month)) - 1];
        if ($language === 'en') {
            return $name . ' ' . $date . ', ' . $year;
        }
        return ($date === 1 ? '1er' : (string) $date) . ' ' . $name . ' ' . $year;
    }
}
