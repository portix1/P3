<?php
declare(strict_types=1);

namespace PortixModule\Newsletter;

use DOMDocument;
use DOMElement;
use DOMNode;
use Portix\Support\SiteMark;
use Portix\Support\Translator;

/**
 * Transforme le texte de l'éditeur en e-mail : styles écrits sur chaque élément, adresses complètes,
 * images du site recopiées en JPEG ou PNG. Le lien de désinscription reste un repère jusqu'à l'envoi.
 */
final class NewsletterMessage
{
    public const UNSUBSCRIBE = '{{P3-UNSUBSCRIBE}}';
    public const UPLOADS = 'var/uploads/newsletter';
    private const FONT = 'font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif';

    public function __construct(private readonly string $root, private readonly array $config, private readonly Translator $translator)
    {
    }

    public function siteUrl(): string
    {
        $url = rtrim(trim((string) ($this->config['site_url'] ?? '')), '/');
        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '';
    }

    public function siteTitle(): string
    {
        return trim((string) ($this->config['title'] ?? '')) ?: 'P3';
    }

    private function color(): string
    {
        return SiteMark::describe($this->root, '', $this->siteTitle(), (string) ($this->config['site_url'] ?? ''))['color'];
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function absolute(string $href): string
    {
        $href = trim($href);
        if (preg_match('~^(https?:|mailto:|tel:)~i', $href) === 1) {
            return $href;
        }
        if ($href === '' || $href[0] === '#' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $href) === 1) {
            return '';
        }
        return $this->siteUrl() . '/' . ltrim($href, './');
    }

    /** @return array{html:string,text:string} la lettre complète */
    public function letter(string $subject, string $preheader, string $body): array
    {
        [$content, $text] = $this->convert($body);
        $why = sprintf($this->translator->text('newsletter_mail_why'), $this->siteTitle());
        return [
            'html' => $this->layout($subject, $preheader, $content,
                self::e($why) . '<br><a href="' . self::UNSUBSCRIBE . '" style="color:#555555">' . self::e($this->translator->text('newsletter_mail_leave')) . '</a>'),
            'text' => $subject . "\n\n" . $text . "\n\n-- \n" . $why . "\n" . $this->translator->text('newsletter_mail_leave') . ' : ' . self::UNSUBSCRIBE . "\n",
        ];
    }

    /** @return array{html:string,text:string} la demande de confirmation */
    public function confirmation(string $link): array
    {
        $intro = sprintf($this->translator->text('newsletter_mail_confirm_intro'), $this->siteTitle());
        $button = $this->translator->text('newsletter_mail_confirm_button');
        $ignore = $this->translator->text('newsletter_mail_confirm_ignore');
        $content = '<p style="margin:0 0 20px">' . self::e($intro) . '</p>'
            . '<p style="margin:0 0 20px"><a href="' . self::e($link) . '" style="display:inline-block;padding:12px 22px;border-radius:6px;background:' . $this->color()
            . ';color:#ffffff;text-decoration:none;font-weight:700">' . self::e($button) . '</a></p><p style="margin:0;color:#555555">' . self::e($ignore) . '</p>';
        return [
            'html' => $this->layout($this->translator->text('newsletter_mail_confirm_subject'), '', $content, self::e($this->siteTitle())),
            'text' => $intro . "\n\n" . $button . " :\n" . $link . "\n\n" . $ignore . "\n",
        ];
    }

    private function layout(string $title, string $preheader, string $content, string $footer): string
    {
        $color = $this->color();
        $logo = '';
        $path = ltrim((string) ($this->config['seo_publisher_logo'] ?? ''), '/');
        if ($path !== '' && ($image = $this->image($path, 320)) !== null) {
            $width = min(160, $image['width']);
            $logo = '<img src="' . self::e($image['url']) . '" width="' . $width . '" alt="' . self::e($this->siteTitle()) . '" style="display:block;max-width:100%;height:auto;border:0">';
        }
        $home = $this->siteUrl();
        $head = '<a href="' . self::e($home) . '/" style="color:' . $color . ';text-decoration:none;font-size:22px;font-weight:700">'
            . ($logo !== '' ? $logo : self::e($this->siteTitle())) . '</a>';
        return '<!doctype html><html lang="' . self::e((string) ($this->config['lang'] ?? 'fr')) . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><title>' . self::e($title) . '</title></head>'
            . '<body style="margin:0;padding:0;background:#f2f2f2">'
            . ($preheader === '' ? '' : '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all">' . self::e($preheader) . '</div>')
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f2f2"><tr><td align="center" style="padding:16px">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px">'
            . '<tr><td style="padding:20px 24px;border-bottom:4px solid ' . $color . ';' . self::FONT . '">' . $head . '</td></tr>'
            . '<tr><td style="padding:24px;' . self::FONT . ';font-size:16px;line-height:1.6;color:#1f1f1f;word-wrap:break-word;overflow-wrap:anywhere">' . $content . '</td></tr>'
            . '<tr><td style="padding:16px 24px;border-top:1px solid #dddddd;' . self::FONT . ';font-size:13px;line-height:1.5;color:#555555">' . $footer
            . '<br><a href="' . self::e($home) . '/" style="color:#555555">' . self::e($home) . '</a></td></tr></table></td></tr></table></body></html>';
    }

    /** @return array{0:string,1:string} HTML de la lettre et son texte brut */
    private function convert(string $body): array
    {
        $body = trim(\PortixHtmlSanitizer::clean($body));
        if ($body === '') {
            return ['', ''];
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="p3nl">' . $body . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->getElementById('p3nl');
        if (!$root) {
            return [self::e(strip_tags($body)), strip_tags($body)];
        }
        $this->style($root);
        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $document->saveHTML($child);
        }
        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+\n/', "\n", $this->text($root))));
        return [$html, $text];
    }

    private function style(DOMElement $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($node->nodeName);
            $class = ' ' . $node->getAttribute('class') . ' ';
            // Les messageries n'affichent ni vidéos ni formules mises en forme.
            if (str_contains($class, ' portix-video ')) {
                $node->parentNode->removeChild($node);
                continue;
            }
            if ($tag === 'img') {
                $this->styleImage($node);
                continue;
            }
            $this->style($node);
            $styles = [
                'p' => 'margin:0 0 14px', 'h1' => 'margin:20px 0 12px;font-size:26px;line-height:1.3', 'h2' => 'margin:20px 0 10px;font-size:22px;line-height:1.3',
                'h3' => 'margin:18px 0 8px;font-size:18px;line-height:1.3', 'h4' => 'margin:16px 0 8px;font-size:16px', 'ul' => 'margin:0 0 14px;padding-left:24px',
                'ol' => 'margin:0 0 14px;padding-left:24px', 'li' => 'margin:0 0 4px', 'blockquote' => 'margin:0 0 14px;padding:4px 14px;border-left:4px solid #cccccc;color:#444444',
                'pre' => 'margin:0 0 14px;padding:10px;background:#f4f4f4;white-space:pre-wrap;font-size:13px', 'table' => 'border-collapse:collapse;width:100%;margin:0 0 14px',
                'th' => 'border:1px solid #cccccc;padding:6px;text-align:left;background:#f4f4f4', 'td' => 'border:1px solid #cccccc;padding:6px;vertical-align:top',
                'figure' => 'margin:0 0 14px', 'figcaption' => 'font-size:13px;color:#555555', 'a' => 'color:' . $this->color(),
            ];
            $style = [$styles[$tag] ?? ''];
            $keep = trim($node->getAttribute('style'));
            if ($keep !== '') {
                $style[] = rtrim($keep, ';');
            }
            if (preg_match('/ ql-align-(center|right|justify) /', $class, $align) === 1) {
                $style[] = 'text-align:' . $align[1];
            }
            if (preg_match('/ ql-indent-([1-8]) /', $class, $indent) === 1) {
                $style[] = 'padding-left:' . (int) $indent[1] * 24 . 'px';
            }
            if (preg_match('/ ql-size-(small|large|huge) /', $class, $size) === 1) {
                $style[] = 'font-size:' . ['small' => 13, 'large' => 20, 'huge' => 30][$size[1]] . 'px';
            }
            if (str_contains($class, ' portix-callout ')) {
                $style[] = 'margin:0 0 14px;padding:12px 14px;border:1px solid #cccccc;border-radius:6px;background:#f8f8f8';
            }
            if ($tag === 'a') {
                $href = $this->absolute($node->getAttribute('href'));
                if ($href === '') {
                    $node->removeAttribute('href');
                } else {
                    $node->setAttribute('href', $href);
                }
                $node->removeAttribute('target');
                $node->removeAttribute('rel');
            }
            foreach (['class', 'data-list', 'data-width', 'data-zoom', 'data-decorative', 'data-latex', 'data-display'] as $attribute) {
                $node->removeAttribute($attribute);
            }
            $style = implode(';', array_filter($style));
            if ($style !== '') {
                $node->setAttribute('style', $style);
            }
        }
    }

    private function styleImage(DOMElement $node): void
    {
        $image = $this->image((string) strtok($node->getAttribute('src'), '?'), 1200);
        if ($image === null) {
            $node->parentNode->removeChild($node);
            return;
        }
        $percent = (int) ($node->getAttribute('data-width') ?: ($node->parentNode instanceof DOMElement ? $node->parentNode->getAttribute('data-width') : ''));
        $width = min(552, $image['width']);
        if ($percent >= 10 && $percent < 100) {
            $width = min($width, (int) round(552 * $percent / 100));
        }
        $alt = $node->getAttribute('alt');
        foreach (iterator_to_array($node->attributes) as $attribute) {
            $node->removeAttribute($attribute->name);
        }
        $node->setAttribute('src', $image['url']);
        $node->setAttribute('width', (string) $width);
        $node->setAttribute('alt', $alt);
        $node->setAttribute('style', 'display:block;max-width:100%;height:auto;border:0;margin:0 auto');
    }

    /** @return array{url:string,width:int}|null copie lisible par toutes les messageries d'une image du site */
    public function image(string $source, int $maximum): ?array
    {
        $source = ltrim($source, './');
        if (preg_match('~^var/uploads/(images|galerie|newsletter)/[A-Za-z0-9_.-]+\.(jpe?g|png|webp)$~i', $source) !== 1 || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $file = $this->root . '/' . $source;
        if (!is_file($file) || is_link($file) || filesize($file) > 12582912) {
            return null;
        }
        $size = @getimagesize($file);
        if (!$size || $size[0] * $size[1] > 25000000) {
            return null;
        }
        $transparent = self::transparent($file, $size['mime']);
        $directory = $this->directory();
        $name = substr(hash('sha256', $source . '|' . filemtime($file) . '|' . filesize($file) . '|' . $maximum), 0, 32) . ($transparent ? '.png' : '.jpg');
        $target = $directory . '/' . $name;
        if (!is_file($target)) {
            $original = @imagecreatefromstring((string) file_get_contents($file));
            if ($original === false) {
                return null;
            }
            $scale = min(1.0, $maximum / max($size[0], $size[1]));
            $width = max(1, (int) round($size[0] * $scale));
            $height = max(1, (int) round($size[1] * $scale));
            $copy = imagecreatetruecolor($width, $height);
            if ($transparent) {
                imagealphablending($copy, false);
                imagesavealpha($copy, true);
            } else {
                imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
            }
            imagecopyresampled($copy, $original, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
            $transparent ? imagepng($copy, $target) : imagejpeg($copy, $target, 84);
        }
        $written = @getimagesize($target);
        return $written ? ['url' => $this->siteUrl() . '/' . self::UPLOADS . '/' . $name, 'width' => (int) $written[0]] : null;
    }

    private static function transparent(string $file, string $mime): bool
    {
        if (!in_array($mime, ['image/png', 'image/webp'], true)) {
            return false;
        }
        $image = @imagecreatefromstring((string) file_get_contents($file));
        if ($image === false) {
            return false;
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        $stepX = max(1, intdiv(imagesx($image), 40));
        $stepY = max(1, intdiv(imagesy($image), 40));
        for ($x = 0; $x < imagesx($image); $x += $stepX) {
            for ($y = 0; $y < imagesy($image); $y += $stepY) {
                if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) > 8) {
                    return true;
                }
            }
        }
        return false;
    }

    private function directory(): string
    {
        $directory = $this->root . '/' . self::UPLOADS;
        if (is_link($directory) || (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory))) {
            throw new \RuntimeException('newsletter_error_storage');
        }
        if (!is_file($directory . '/.htaccess')) {
            copy(dirname(__DIR__) . '/assets/uploads.htaccess', $directory . '/.htaccess');
        }
        if (!is_file($directory . '/.p3-owner')) {
            file_put_contents($directory . '/.p3-owner', 'newsletter');
        }
        return $directory;
    }

    private function text(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return (string) preg_replace('/\s+/u', ' ', $node->nodeValue);
        }
        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= $this->text($child);
        }
        $tag = strtolower($node->nodeName);
        if ($tag === 'br') {
            return "\n";
        }
        if ($tag === 'img') {
            return $node instanceof DOMElement && $node->getAttribute('alt') !== '' ? '[' . $node->getAttribute('alt') . "]\n" : '';
        }
        if ($tag === 'a' && $node instanceof DOMElement && $node->getAttribute('href') !== '' && trim($text) !== $node->getAttribute('href')) {
            return $text . ' (' . $node->getAttribute('href') . ')';
        }
        if ($tag === 'li') {
            return '- ' . trim($text) . "\n";
        }
        if (in_array($tag, ['td', 'th'], true)) {
            return trim($text) . ' | ';
        }
        if (in_array($tag, ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'ul', 'ol', 'table', 'figure', 'pre', 'div'], true)) {
            return trim($text) . "\n\n";
        }
        if (in_array($tag, ['tr', 'figcaption', 'caption'], true)) {
            return trim($text) . "\n";
        }
        return $text;
    }
}
