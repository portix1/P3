<?php
declare(strict_types=1);

namespace PortixModule\Flux;

use Portix\Support\HumanDate;
use Portix\Support\Translator;

/** HTML de l'écran d'administration. Toute valeur est échappée ici. */
final class FluxAdminView
{
    public function __construct(private readonly Translator $t, private readonly string $csrf)
    {
    }

    public function page(array $sources, string $address, ?array $found, string $error): string
    {
        $html = '<header class="page-heading"><h1>' . $this->x('flux_admin') . '</h1><p>' . $this->x('flux_admin_intro') . '</p></header>'
            . ($error === '' ? '' : '<p class="status-message flux-warning" role="alert">' . self::e($error) . '</p>');
        if ($found !== null) {
            return $html . $this->preview($found);
        }
        if (count($sources) < FluxRepository::MAX_SOURCES) {
            $html .= '<section class="flux-box"><h2>' . $this->x('flux_add_title') . '</h2>' . $this->form('look', [],
                '<label><span>' . $this->x('flux_address') . '</span><input type="text" inputmode="url" name="address" maxlength="1000" required autocomplete="off" placeholder="www.exemple.org" value="' . self::e($address) . '"></label>'
                . '<button type="submit" class="button">' . $this->x('flux_look') . '</button>')
                . '<p class="field-help">' . $this->x('flux_address_help') . '</p></section>';
        }
        if ($sources === []) {
            return $html;
        }
        $html .= '<h2>' . $this->x('flux_sources') . '</h2><ul class="flux-sources">';
        foreach ($sources as $source) {
            $html .= $this->source($source);
        }
        return $html . '</ul><section class="flux-box"><h2>' . $this->x('flux_show_title') . '</h2><p>' . self::e(sprintf($this->t->text('flux_show_home'), Flux::title($sources, $this->t)))
            . ' <a href="Admin-home.html">' . $this->x('flux_show_home_link') . '</a></p><p>' . $this->x('flux_show_menu')
            . ' <a href="Admin-menu.html">' . $this->x('flux_show_menu_link') . '</a></p><p><a href="flux.html">' . $this->x('flux_view') . '</a></p></section>';
    }

    private function preview(array $found): string
    {
        $feed = $found['feed'];
        $name = $feed['title'] !== '' ? $feed['title'] : (string) parse_url($found['answer']['url'], PHP_URL_HOST);
        $html = '<section class="flux-box"><h2>' . $this->x('flux_found') . '</h2><ul class="flux-preview">';
        foreach (array_slice($feed['items'], 0, 5) as $item) {
            $html .= '<li><strong>' . self::e($item['title']) . '</strong><span>'
                . self::e($item['date'] === null ? $this->t->text('flux_no_date') : HumanDate::format($item['date'], $this->t, false)) . '</span></li>';
        }
        $html .= '</ul></section>' . $this->form('add', ['address' => $found['answer']['url']],
            $this->nameField($name) . '<button type="submit" class="button">' . $this->x('flux_add') . '</button>'
            . '<a class="button button-quiet" href="Admin-flux.html">' . $this->x('flux_cancel') . '</a>')
            . '<p class="field-help">' . $this->x('flux_name_help') . '</p>';
        if ($found['others'] === []) {
            return $html;
        }
        $html .= '<details class="flux-box"><summary>' . $this->x('flux_others') . '</summary>';
        foreach ($found['others'] as $other) {
            $html .= $this->form('look', ['address' => $other], '<button type="submit" class="button button-quiet">' . self::e($other) . '</button>');
        }
        return $html . '</details>';
    }

    private function source(array $source): string
    {
        $id = ['id' => (string) $source['id']];
        $read = HumanDate::format(gmdate('Y-m-d H:i:s', (int) $source['last_success']), $this->t);
        $state = '<span>' . self::e(sprintf($this->t->text((int) $source['items'] === 1 ? 'flux_state_one' : 'flux_state'), (int) $source['items'], $read)) . '</span>';
        if ((int) $source['failures'] > 0) {
            $state .= '<span class="flux-warning">' . $this->x('flux_state_error') . ' ' . self::e($this->t->text((string) $source['last_error'])) . '</span>';
        }
        return '<li><strong>' . self::e($source['name']) . '</strong><span>' . self::e($source['feed_url']) . '</span>' . $state
            . '<div class="table-actions">' . $this->form('refresh', $id, '<button type="submit" class="button button-quiet">' . $this->x('flux_refresh') . '</button>')
            . $this->form('remove', $id, '<button type="submit" class="button-danger">' . $this->x('flux_remove') . '</button>') . '</div>'
            . '<details><summary>' . $this->x('flux_rename') . '</summary>' . $this->form('rename', $id,
                $this->nameField((string) $source['name']) . '<button type="submit" class="button">' . $this->x('flux_save') . '</button>') . '</details></li>';
    }

    private function nameField(string $name): string
    {
        return '<label><span>' . $this->x('flux_name') . '</span><input type="text" name="name" maxlength="120" required value="' . self::e($name) . '"></label>';
    }

    private function form(string $action, array $fields, string $content): string
    {
        $html = '<form method="post" action="Admin-flux.html" class="flux-form"><input type="hidden" name="csrf_token" value="' . self::e($this->csrf) . '">'
            . '<input type="hidden" name="flux_action" value="' . $action . '">';
        foreach ($fields as $name => $value) {
            $html .= '<input type="hidden" name="' . $name . '" value="' . self::e($value) . '">';
        }
        return $html . $content . '</form>';
    }

    private static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function x(string $key): string
    {
        return self::e($this->t->text($key));
    }
}
