<?php
declare(strict_types=1);

namespace PortixModule\Agenda;

use Portix\Support\Translator;

/** HTML des écrans d'administration. Toute valeur est échappée ici. */
final class AgendaAdminView
{
    public function __construct(private readonly Agenda $agenda, private readonly Translator $t, private readonly string $csrf)
    {
    }

    private static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function x(string $key): string
    {
        return self::e($this->t->text($key));
    }

    private function token(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . self::e($this->csrf) . '">';
    }

    private function header(string $title, string $intro = ''): string
    {
        return '<header class="page-heading"><p class="eyebrow">' . $this->x('agenda') . '</p><h1>' . $title . '</h1>'
            . ($intro === '' ? '' : '<p>' . $intro . '</p>') . '</header>';
    }

    private function message(string $message, bool $error): string
    {
        return $message === '' ? '' : '<p class="status-message' . ($error ? ' agenda-error' : '') . '" role="' . ($error ? 'alert' : 'status') . '">' . self::e($message) . '</p>';
    }

    private function action(string $action, int $id, string $label, string $class = 'button button-quiet', string $confirm = ''): string
    {
        return '<form method="post" action="Admin-agenda.html" class="inline-action"' . ($confirm === '' ? '' : ' data-agenda-confirm="' . self::e($confirm) . '"') . '>'
            . $this->token() . '<input type="hidden" name="agenda_action" value="' . $action . '"><input type="hidden" name="id" value="' . $id . '">'
            . '<button type="submit" class="' . $class . '">' . self::e($label) . '</button></form>';
    }

    public function listing(array $events, string $tab, string $search, int $deleted, bool $contactAvailable, string $message, bool $error): string
    {
        $html = $this->header($this->x('agenda_admin'), $this->x('agenda_admin_help')) . $this->message($message, $error)
            . '<p><a class="button" href="Admin-agenda-new.html">' . $this->x('agenda_new') . '</a></p><nav class="agenda-tabs">';
        foreach (['upcoming', 'past', 'drafts', 'deleted'] as $name) {
            if ($name === 'deleted' && $deleted === 0 && $tab !== 'deleted') {
                continue;
            }
            $html .= '<a href="Admin-agenda.html?onglet=' . $name . '"' . ($tab === $name ? ' aria-current="page"' : '') . '>' . $this->x('agenda_tab_' . $name) . '</a>';
        }
        $html .= '</nav><form method="get" action="Admin-agenda.html" class="agenda-search"><input type="hidden" name="onglet" value="' . self::e($tab) . '">'
            . '<label>' . $this->x('agenda_search') . ' <input type="search" name="q" value="' . self::e($search) . '" maxlength="80"></label> <button type="submit">' . $this->x('agenda_search_button') . '</button></form>';
        if ($events === []) {
            return $html . '<p>' . $this->x('agenda_empty_list') . '</p>';
        }
        $html .= '<ul class="agenda-admin-list">';
        foreach ($events as $event) {
            $id = (int) $event['id'];
            $html .= '<li><div><strong>' . self::e($event['title']) . '</strong><span>'
                . self::e(implode(' · ', array_filter([$this->agenda->span($event), (string) $event['place_name']]))) . '</span>';
            if ($event['booking'] === 'contact' && !$contactAvailable) {
                $html .= '<span class="agenda-warning">' . $this->x('agenda_no_contact') . '</span>';
            }
            $html .= '</div><div class="table-actions">';
            if ($event['deleted_at'] !== null) {
                $html .= $this->action('restore', $id, $this->t->text('agenda_restore'))
                    . $this->action('purge', $id, $this->t->text('agenda_purge'), 'button-danger', $this->t->text('agenda_purge_confirm'));
            } else {
                $html .= '<a class="button" href="Admin-agenda-edit-' . $id . '.html">' . $this->x('agenda_modify') . '</a>'
                    . '<a class="button button-quiet" href="Admin-agenda-new.html?copie=' . $id . '">' . $this->x('agenda_duplicate') . '</a>';
                if ($event['status'] === 'published') {
                    $html .= '<a class="button button-quiet" href="agenda-' . self::e($event['slug']) . '.html">' . $this->x('agenda_view') . '</a>';
                }
                $html .= $this->action('delete', $id, $this->t->text('agenda_delete'), 'button-danger');
            }
            $html .= '</div></li>';
        }
        return $html . '</ul>';
    }

    private function input(string $label, string $name, string $value, string $type = 'text', string $extra = '', string $class = ''): string
    {
        return '<label' . ($class === '' ? '' : ' class="' . $class . '"') . '><span>' . $label . '</span><input type="' . $type . '" name="' . $name . '" value="' . self::e($value) . '" ' . $extra . '></label>';
    }

    private function radios(string $name, array $choices, string $current): string
    {
        $html = '<div class="agenda-choices">';
        foreach ($choices as $value => $label) {
            $html .= '<label><input type="radio" name="' . $name . '" value="' . $value . '"' . ($value === $current ? ' checked' : '') . '> <span>' . self::e($label) . '</span></label>';
        }
        return $html . '</div>';
    }

    private function dateRow(string $key, array $date): string
    {
        $n = 'dates[' . $key . ']';
        $check = fn (string $field): string => '<label class="agenda-check"><input type="checkbox" name="' . $n . '[' . $field . ']" value="1"' . (!empty($date[$field]) ? ' checked' : '') . '> <span>' . $this->x('agenda_field_' . $field) . '</span></label>';
        return '<div class="agenda-date" data-agenda-date><input type="hidden" name="' . $n . '[id]" value="' . (int) ($date['id'] ?? 0) . '">'
            . $this->input($this->x('agenda_field_day'), $n . '[day]', (string) ($date['day'] ?? ''), 'date')
            . $this->input($this->x('agenda_field_time'), $n . '[time]', (string) ($date['time'] ?? ''), 'time')
            . $this->input($this->x('agenda_field_note'), $n . '[note]', (string) ($date['note'] ?? ''), 'text', 'maxlength="200"')
            . $check('sold_out') . $check('cancelled')
            . $this->input($this->x('agenda_field_postponed_from'), $n . '[postponed_from]', (string) ($date['postponed_from'] ?? ''), 'date')
            . '<button type="button" class="button button-quiet" data-agenda-remove hidden>' . $this->x('agenda_remove_date') . '</button></div>';
    }

    /** 1.1.0 : ajoute d'un coup les séances qui reviennent ; chacune reste modifiable et retirable. Sans script, rien ne s'affiche. */
    private function repeat(): string
    {
        $options = '';
        foreach (['week', 'fortnight', 'month_weekday', 'month_last', 'month_day'] as $every) {
            $options .= '<option value="' . $every . '" data-label="' . $this->x('agenda_repeat_' . $every) . '">' . $this->x('agenda_repeat_' . $every) . '</option>';
        }
        $ranks = implode('|', array_map(fn (int $n): string => $this->t->text('agenda_rank_' . $n), [1, 2, 3, 4]));

        return '<details class="agenda-repeat" data-agenda-repeat hidden data-ranks="' . self::e($ranks) . '"'
            . ' data-none="' . $this->x('agenda_repeat_missing') . '" data-added="' . $this->x('agenda_repeat_added') . '"'
            . ' data-nothing="' . $this->x('agenda_repeat_nothing') . '" data-full="' . $this->x('agenda_repeat_full') . '">'
            . '<summary>' . $this->x('agenda_repeat') . '</summary><p class="field-help">' . $this->x('agenda_repeat_help') . '</p>'
            . '<label><span>' . $this->x('agenda_repeat_every') . '</span><select data-repeat-every>' . $options . '</select></label>'
            . '<label><span>' . $this->x('agenda_repeat_until') . '</span><input type="date" data-repeat-until></label>'
            . '<button type="button" class="button button-quiet" data-repeat-apply>' . $this->x('agenda_repeat_apply') . '</button>'
            . '<p role="status" data-repeat-status></p></details>';
    }

    public function form(array $form, ?array $event, array $categories, array $places, string $message, bool $error): string
    {
        $new = $event === null;
        $published = !$new && $event['status'] === 'published';
        $action = $new ? 'Admin-agenda-new.html' : 'Admin-agenda-edit-' . (int) $event['id'] . '.html';
        $html = $this->header($this->x($new ? 'agenda_new' : 'agenda_edit')) . $this->message($message, $error)
            . '<form method="post" action="' . $action . '" class="agenda-form" data-unsaved-warning="1">' . $this->token()
            . '<input type="hidden" name="updated_at" value="' . self::e($event['updated_at'] ?? '') . '">'
            // Le bouton qu'active la touche Entrée : jamais « Publier » par surprise.
            . '<button type="submit" name="agenda_action" value="' . ($published ? 'save' : 'draft') . '" class="visually-hidden" tabindex="-1" aria-hidden="true">' . $this->x($published ? 'agenda_save' : 'agenda_save_draft') . '</button>';

        $html .= '<fieldset><legend>' . $this->x('agenda_section_event') . '</legend>'
            . $this->input($this->x('agenda_field_title'), 'title', $form['title'], 'text', 'maxlength="200" required')
            . '<label><span>' . $this->x('agenda_field_category') . '</span><select name="category_id"><option value="0">' . $this->x('agenda_no_category') . '</option>';
        foreach ($categories as $category) {
            $html .= '<option value="' . (int) $category['id'] . '"' . ((int) $category['id'] === (int) $form['category_id'] ? ' selected' : '') . '>' . self::e($category['name']) . '</option>';
        }
        $html .= '</select></label>' . $this->input($this->x('agenda_field_summary'), 'summary', $form['summary'], 'text', 'maxlength="300"') . '</fieldset>';

        $html .= '<fieldset data-agenda-mode><legend>' . $this->x('agenda_section_dates') . '</legend>'
            . $this->radios('mode', ['dates' => $this->t->text('agenda_mode_dates'), 'period' => $this->t->text('agenda_mode_period')], $form['mode'])
            . '<div data-show-for="mode=period">' . $this->input($this->x('agenda_field_period_start'), 'period_start', $form['period_start'], 'date')
            . $this->input($this->x('agenda_field_period_end'), 'period_end', $form['period_end'], 'date')
            . $this->input($this->x('agenda_field_hours'), 'hours', $form['hours'], 'text', 'maxlength="200"')
            . '<p class="field-help">' . $this->x('agenda_dates_help_period') . '</p></div><div data-agenda-dates>';
        $rows = $form['dates'] === [] ? [[]] : array_values($form['dates']);
        foreach ($rows as $key => $date) {
            $html .= $this->dateRow((string) $key, $date);
        }
        $html .= '</div><template data-agenda-template>' . $this->dateRow('__key__', []) . '</template>'
            . '<button type="button" class="button button-quiet" data-agenda-add hidden>' . $this->x('agenda_add_date') . '</button>'
            . $this->repeat() . '</fieldset>';

        $html .= '<fieldset><legend>' . $this->x('agenda_field_image') . '</legend>'
            . '<label><span>' . $this->x('agenda_field_image') . '</span><input type="text" name="image" value="' . self::e($form['image']) . '" maxlength="500" placeholder="var/uploads/images/image.webp" data-p3-image-field></label>'
            . $this->input($this->x('agenda_field_image_alt'), 'image_alt', $form['image_alt'], 'text', 'maxlength="300"') . '</fieldset>';

        $html .= '<fieldset><legend>' . $this->x('agenda_section_place') . '</legend><label><span>' . $this->x('agenda_field_place') . '</span><select name="place_id">';
        $selected = $form['place_id'];
        if ($selected === '' && $places !== []) {
            $selected = (string) $places[0]['id'];
        }
        foreach ($places as $place) {
            $name = $place['is_default'] ? sprintf($this->t->text('agenda_place_default'), $place['name']) : $place['name'];
            $html .= '<option value="' . (int) $place['id'] . '"' . ($selected === (string) $place['id'] ? ' selected' : '') . '>' . self::e($name) . '</option>';
        }
        $html .= '<option value="new"' . ($selected === 'new' || $places === [] ? ' selected' : '') . '>' . $this->x('agenda_place_new') . '</option></select></label>'
            . '<div data-show-for="place_id=new">' . $this->input($this->x('agenda_field_place_name'), 'place_name', $form['place_name'], 'text', 'maxlength="160"')
            . $this->input($this->x('agenda_field_address'), 'place_address', $form['place_address'], 'text', 'maxlength="300"')
            . $this->input($this->x('agenda_field_map'), 'place_map_url', $form['place_map_url'], 'url', 'maxlength="2000" placeholder="https://"') . '</div>'
            . '<p><span>' . $this->x('agenda_field_price') . '</span></p>'
            . $this->radios('price_kind', ['free' => $this->t->text('agenda_price_kind_free'), 'open' => $this->t->text('agenda_price_kind_open'),
                'single' => $this->t->text('agenda_price_kind_single'), 'presale' => $this->t->text('agenda_price_kind_presale')], $form['price_kind'])
            . '<div data-show-for="price_kind=single|presale">' . $this->input($this->x('agenda_field_amount'), 'price', $form['price'], 'text', 'inputmode="decimal" maxlength="20"') . '</div>'
            . '<div data-show-for="price_kind=presale">' . $this->input($this->x('agenda_field_amount_door'), 'price_door', $form['price_door'], 'text', 'inputmode="decimal" maxlength="20"') . '</div>'
            . $this->input($this->x('agenda_field_price_note'), 'price_note', $form['price_note'], 'text', 'maxlength="200"')
            . '<p><span>' . $this->x('agenda_field_booking') . '</span></p>'
            . $this->radios('booking', ['none' => $this->t->text('agenda_booking_none'), 'contact' => $this->t->text('agenda_booking_contact'), 'external' => $this->t->text('agenda_booking_external')], $form['booking'])
            . '<div data-show-for="booking=external">' . $this->input($this->x('agenda_field_booking_url'), 'booking_url', $form['booking_url'], 'url', 'maxlength="2000" placeholder="https://"') . '</div></fieldset>';

        $html .= '<fieldset><legend>' . $this->x('agenda_field_body') . '</legend>'
            . '<div class="portix-editor" data-portix-editor="1" data-editor-label="' . $this->x('agenda_field_body') . '" data-upload-url="Admin-agenda-upload-image.html">'
            . '<textarea class="portix-editor-source" name="body" rows="14">' . self::e($form['body']) . '</textarea><div class="portix-editor-surface"></div></div>'
            . '<label><span>' . $this->x('agenda_field_practical') . '</span><textarea name="practical" rows="4" maxlength="2000">' . self::e($form['practical']) . '</textarea></label></fieldset>';

        $button = fn (string $value, string $label, string $class = '', string $extra = ''): string => '<button type="submit" name="agenda_action" value="' . $value . '"' . ($class === '' ? '' : ' class="' . $class . '"') . $extra . '>' . $this->x($label) . '</button>';
        $html .= '<div class="form-actions">';
        $html .= $published
            ? $button('save', 'agenda_save') . $button('unpublish', 'agenda_unpublish', 'button button-quiet')
            : $button('draft', 'agenda_save_draft') . $button('publish', 'agenda_publish');
        $html .= $button('preview', 'agenda_preview', 'button button-quiet', ' formtarget="_blank" formnovalidate data-preview-submit="1"')
            . '<a class="button button-quiet" href="Admin-agenda.html">' . $this->x('agenda_cancel') . '</a></div></form>';
        return $html;
    }

    public function settings(array $settings, array $places, array $categories, string $message, bool $error): string
    {
        $form = fn (string $action, string $inner, string $class = 'settings-form'): string => '<form method="post" action="Admin-agenda-settings.html" class="' . $class . '"' . ($action === 'settings' ? ' data-p3-draft' : '') . '>'
            . $this->token() . '<input type="hidden" name="agenda_action" value="' . $action . '">' . $inner . '</form>';
        $html = $this->header($this->x('agenda_settings'), $this->x('agenda_settings_intro')) . $this->message($message, $error);
        $html .= $form('settings', '<label><span>' . $this->x('agenda_settings_practical') . '</span><textarea name="practical" rows="5" maxlength="2000">' . self::e($settings['practical']) . '</textarea></label>'
            . $this->input($this->x('agenda_settings_email'), 'booking_email', (string) $settings['booking_email'], 'email', 'maxlength="254"')
            . '<div class="form-actions"><button type="submit">' . $this->x('agenda_settings_save') . '</button></div>');

        $placeFields = fn (array $p): string => $this->input($this->x('agenda_field_place_name'), 'place_name', (string) ($p['name'] ?? ''), 'text', 'maxlength="160" required')
            . $this->input($this->x('agenda_field_address'), 'place_address', (string) ($p['address'] ?? ''), 'text', 'maxlength="300"')
            . $this->input($this->x('agenda_field_map'), 'place_map_url', (string) ($p['map_url'] ?? ''), 'url', 'maxlength="2000" placeholder="https://"');
        $html .= '<h2>' . $this->x('agenda_places_title') . '</h2>';
        foreach ($places as $place) {
            $html .= $form('place_save', '<input type="hidden" name="id" value="' . (int) $place['id'] . '">' . $placeFields($place)
                . '<label class="agenda-check"><input type="checkbox" name="is_default" value="1"' . ($place['is_default'] ? ' checked' : '') . '> <span>' . $this->x('agenda_make_default') . '</span></label>'
                . '<div class="form-actions"><button type="submit">' . $this->x('agenda_save') . '</button>'
                . ((int) $place['uses'] === 0 ? '<button type="submit" name="agenda_action" value="place_delete" class="button-danger" formnovalidate>' . $this->x('agenda_delete') . '</button>' : '') . '</div>');
        }
        $html .= $form('place_save', $placeFields([]) . '<div class="form-actions"><button type="submit">' . $this->x('agenda_add_place') . '</button></div>');

        $html .= '<h2>' . $this->x('agenda_categories') . '</h2>';
        foreach ($categories as $category) {
            $html .= $form('category_save', '<input type="hidden" name="id" value="' . (int) $category['id'] . '">'
                . $this->input($this->x('agenda_field_category_name'), 'name', (string) $category['name'], 'text', 'maxlength="80" required')
                . '<div class="form-actions"><button type="submit">' . $this->x('agenda_save') . '</button>'
                . '<button type="submit" name="agenda_action" value="category_delete" class="button-danger" formnovalidate>' . $this->x('agenda_delete') . '</button></div>', 'settings-form agenda-inline');
        }
        $html .= $form('category_save', $this->input($this->x('agenda_field_category_name'), 'name', '', 'text', 'maxlength="80" required')
            . '<div class="form-actions"><button type="submit">' . $this->x('agenda_add_category') . '</button></div>', 'settings-form agenda-inline');
        return $html;
    }
}
