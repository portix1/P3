<?php
declare(strict_types=1);

namespace Portix\Configuration;

use InvalidArgumentException;
use Portix\Http\Request;

/**
 * Moteur de formulaire commun à la page de configuration et à l'assistant :
 * il construit les lignes à afficher, valide et prépare l'écriture, à partir
 * des seules déclarations de SettingDefinition.
 */
final class SettingsForm
{
    /**
     * @param array<string, mixed> $texts messages (langue générale + textes des réglages)
     * @param array<string, list<array{value:string,label:string}>> $choices listes pour les réglages à choix, par fournisseur
     * @param list<string> $blockedValues valeurs de thème refusées à l'activation (thème incompatible)
     */
    public function __construct(
        private readonly array $texts,
        private readonly array $choices = [],
        private readonly array $blockedValues = [],
    ) {
    }

    /**
     * Textes des réglages : var/lang/settings/<langue>.php, complété par le français.
     * Ils sont chargés par l'administration seulement, jamais par le site public.
     *
     * @return array<string, string>
     */
    public static function texts(string $root, string $language): array
    {
        $load = static function (string $code) use ($root): array {
            $file = rtrim($root, '/\\') . '/var/lang/settings/' . basename($code) . '.php';
            if (!is_file($file)) {
                return [];
            }
            $messages = (static fn (): mixed => require $file)();
            return is_array($messages) ? $messages : [];
        };
        return array_replace($load('fr'), $load($language));
    }

    public function text(string $key, string $fallback = ''): string
    {
        $value = $this->texts[$key] ?? null;
        return is_scalar($value) ? (string) $value : $fallback;
    }

    /**
     * Valeur actuelle d'un réglage, telle qu'on l'affiche dans son champ.
     *
     * @param array<string, mixed> $config
     */
    public static function currentValue(SettingDefinition $definition, array $config): string|int|bool
    {
        $value = $config[$definition->key] ?? $definition->default;
        if ($definition->type === 'page') {
            return (Request::normalizeHomePageTarget((string) $value) ?? 'news') . '.html';
        }
        if ($definition->type === 'toggle') {
            return (bool) $value;
        }
        if ($definition->type === 'number') {
            return (int) $value;
        }
        if ($definition->type === 'choices') {
            // Plusieurs cases : valeur canonique « a,b », dans l'ordre des options déclarées.
            $selected = is_array($value) ? array_map('strval', $value) : self::split((string) $value);
            return implode(',', array_values(array_intersect(is_array($definition->options) ? $definition->options : [], $selected)));
        }
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Lignes à afficher.
     *
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $config valeurs en cours, par clé de stockage
     * @param array<string, string> $draft valeurs saisies (par nom de champ), prioritaires sur la configuration
     * @param array<string, string> $errors messages d'erreur par nom de champ
     * @return list<array<string, mixed>>
     */
    public function rows(array $definitions, array $config, string $context = 'page', array $draft = [], array $errors = []): array
    {
        $rows = [];
        foreach ($definitions as $definition) {
            $value = array_key_exists($definition->name, $draft)
                ? $draft[$definition->name]
                : self::currentValue($definition, $config);
            $label = $this->text($definition->textKey('label'), $definition->name);
            $question = $this->text($definition->textKey('question'));
            $paragraphs = [];
            foreach (preg_split('/\R{2,}/', trim($this->text($definition->textKey('teaching')))) ?: [] as $paragraph) {
                if (trim($paragraph) !== '') {
                    $paragraphs[] = ['text' => trim($paragraph)];
                }
            }
            $options = [];
            if (in_array($definition->type, ['choice', 'theme', 'choices'], true)) {
                $picked = $definition->type === 'choices' ? self::split((string) $value) : [(string) $value];
                foreach ($this->optionsFor($definition) as $option) {
                    $options[] = [
                        'value' => $option['value'],
                        'label' => $option['label'],
                        'selected' => in_array($option['value'], $picked, true) ? 'selected' : '',
                        'checked' => in_array($option['value'], $picked, true) ? 'checked' : '',
                    ];
                }
            }
            $rows[] = [
                'name' => $definition->name,
                'id' => 'setting-' . str_replace('_', '-', $definition->name),
                'label' => $context === 'wizard' && $question !== '' ? $question : $label,
                'help' => $this->text($definition->textKey('help')),
                'paragraphs' => $paragraphs,
                'has_teaching' => $paragraphs !== [] ? '1' : '',
                'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
                'checked' => $value === true || $value === '1' ? 'checked' : '',
                'input_type' => $definition->inputType(),
                'maxlength' => $definition->maxLength !== null ? (string) $definition->maxLength : '',
                'placeholder' => $definition->placeholder,
                'required' => $definition->required ? 'required' : '',
                'wide' => $definition->wide ? 'form-grid-wide' : '',
                'text_rows' => (string) $definition->rows,
                'is_textarea' => $definition->type === 'textarea' ? '1' : '',
                'is_select' => in_array($definition->type, ['choice', 'theme'], true) ? '1' : '',
                'is_toggle' => $definition->type === 'toggle' ? '1' : '',
                'is_choices' => $definition->type === 'choices' ? '1' : '',
                'is_image' => $definition->type === 'image' ? '1' : '',
                'picker' => $definition->type === 'page' ? 'data-p3-page-picker' : '',
                'is_input' => in_array($definition->type, ['choice', 'choices', 'theme', 'textarea', 'toggle'], true) ? '' : '1',
                'options' => $options,
                'error' => $errors[$definition->name] ?? '',
                'has_error' => isset($errors[$definition->name]) ? '1' : '',
            ];
        }
        return $rows;
    }

    /**
     * Valide les champs reçus. Un champ absent de la requête garde sa valeur en
     * cours : il n'est ni renvoyé, ni écrasé.
     *
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $post
     * @param array<string, mixed> $config valeurs en cours, par clé de stockage
     * @return array{values: array<string, string|int|bool>, errors: array<string, string>, draft: array<string, string>}
     */
    public function validate(array $definitions, array $post, array $config): array
    {
        $values = [];
        $errors = [];
        $draft = [];
        foreach ($definitions as $definition) {
            if (!array_key_exists($definition->name, $post)) {
                continue;
            }
            $raw = self::posted($post[$definition->name]) ?? '';
            $draft[$definition->name] = $raw;
            try {
                $current = (string) ($config[$definition->key] ?? '');
                $values[$definition->key] = $this->clean($definition, $raw, $current);
            } catch (InvalidArgumentException $error) {
                $errors[$definition->name] = $this->text($error->getMessage(), $error->getMessage());
                if ($error->getMessage() === 'setting_error_too_long' && $definition->maxLength !== null) {
                    $errors[$definition->name] = sprintf($errors[$definition->name], $definition->maxLength);
                }
                if ($error->getMessage() === 'setting_error_invalid' && $this->text($definition->textKey('invalid')) !== '') {
                    $errors[$definition->name] = $this->text($definition->textKey('invalid'));
                }
            }
        }
        return ['values' => $values, 'errors' => $errors, 'draft' => $draft];
    }

    /** @return string|int|bool valeur propre ; lève InvalidArgumentException(clé de message) sinon */
    private function clean(SettingDefinition $definition, string $raw, string $current): string|int|bool
    {
        if ($definition->type === 'toggle') {
            return in_array(strtolower(trim($raw)), ['1', 'on', 'true', 'yes'], true);
        }
        if ($definition->type === 'choices') {
            $allowed = array_column($this->optionsFor($definition), 'value');
            $picked = self::split($raw);
            if (array_diff($picked, $allowed) !== []) {
                throw new InvalidArgumentException('setting_error_choice');
            }
            if ($picked === [] && $definition->required) {
                throw new InvalidArgumentException('setting_error_required');
            }
            return implode(',', array_values(array_intersect($allowed, $picked)));
        }
        $value = trim($raw);
        if (in_array('striptags', $definition->filters, true)) {
            $value = trim(strip_tags($value));
        }
        if (in_array('ltrim_at', $definition->filters, true)) {
            $value = ltrim($value, '@');
        }
        if (in_array('rtrim_slash', $definition->filters, true)) {
            $value = rtrim($value, '/');
        }
        if ($definition->type === 'page') {
            $page = Request::normalizeHomePageTarget($value);
            if ($page === null) {
                throw new InvalidArgumentException('setting_error_invalid');
            }
            return $page;
        }
        if ($value === '') {
            if ($definition->required) {
                throw new InvalidArgumentException('setting_error_required');
            }
            return $definition->type === 'number' ? (int) $definition->default : '';
        }
        if ($definition->maxLength !== null && mb_strlen($value) > $definition->maxLength) {
            throw new InvalidArgumentException('setting_error_too_long');
        }
        if ($definition->pattern !== null && preg_match($definition->pattern, $value) !== 1) {
            throw new InvalidArgumentException('setting_error_invalid');
        }
        switch ($definition->type) {
            case 'email':
                if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    throw new InvalidArgumentException('setting_error_email');
                }
                break;
            case 'url':
                if (filter_var($value, FILTER_VALIDATE_URL) === false
                    || !in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                    throw new InvalidArgumentException('setting_error_url');
                }
                break;
            case 'image':
                // 1.4.2 : images du site seulement ; une valeur déjà enregistrée reste acceptée.
                if (!\Portix\Media\LocalImage::allowedChange($value, (string) $current)) {
                    throw new InvalidArgumentException('setting_error_image_local');
                }
                break;
            case 'choice':
            case 'theme':
                $allowed = array_column($this->optionsFor($definition), 'value');
                if (!in_array($value, $allowed, true)) {
                    throw new InvalidArgumentException('setting_error_choice');
                }
                if ($definition->type === 'theme' && $value !== $current && in_array($value, $this->blockedValues, true)) {
                    throw new InvalidArgumentException('themes_activation_refused');
                }
                break;
            case 'number':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    throw new InvalidArgumentException('setting_error_number');
                }
                $number = (int) $value;
                if (($definition->min !== null && $number < $definition->min) || ($definition->max !== null && $number > $definition->max)) {
                    throw new InvalidArgumentException('setting_error_number');
                }
                return $number;
        }
        return $value;
    }

    /** @return list<string> */
    public static function split(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $item): bool => $item !== ''));
    }

    /** Valeur reçue d'un formulaire : une liste de cases devient « a,b ». */
    public static function posted(mixed $value): ?string
    {
        if (is_array($value)) {
            return implode(',', array_filter(array_map(static fn ($item): string => is_scalar($item) ? trim((string) $item) : '', $value), static fn (string $item): bool => $item !== ''));
        }
        return is_scalar($value) ? (string) $value : null;
    }

    /** @return list<array{value:string,label:string}> */
    private function optionsFor(SettingDefinition $definition): array
    {
        if (is_string($definition->options)) {
            return $this->choices[$definition->options] ?? [];
        }
        if ($definition->type === 'theme') {
            return $this->choices['theme'] ?? [];
        }
        $options = [];
        foreach ($definition->options as $value) {
            $options[] = ['value' => $value, 'label' => $this->text($definition->textKey('option_' . $value), $value)];
        }
        return $options;
    }
}
