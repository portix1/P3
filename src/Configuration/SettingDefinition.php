<?php
declare(strict_types=1);

namespace Portix\Configuration;

use InvalidArgumentException;

/**
 * Declaration unique d'un réglage : la page de configuration et l'assistant
 * se construisent tous deux à partir d'elle.
 *
 * Quatre textes lui sont attachés, dans var/lang/settings/<langue>.php :
 * setting_<nom>_label, _question, _help et _teaching.
 */
final class SettingDefinition
{
    public const TYPES = ['text', 'textarea', 'email', 'url', 'number', 'choice', 'choices', 'toggle', 'image', 'theme', 'page'];
    public const FILTERS = ['striptags', 'rtrim_slash', 'ltrim_at'];

    /**
     * @param list<string>|string $options liste de valeurs, ou nom d'un fournisseur (languages)
     * @param list<string> $filters
     */
    private function __construct(
        public readonly string $name,
        public readonly string $key,
        public readonly string $type,
        public readonly string|int|bool $default,
        public readonly array|string $options,
        public readonly ?int $min,
        public readonly ?int $max,
        public readonly ?int $maxLength,
        public readonly ?string $pattern,
        public readonly bool $required,
        public readonly bool $advanced,
        public readonly string $panel,
        public readonly array $filters,
        public readonly bool $wide,
        public readonly int $rows,
        public readonly string $placeholder,
        public readonly string $owner,
        public readonly string $storage,
        public readonly string $defaultLabel,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $name = (string) ($data['name'] ?? '');
        if (preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $name) !== 1) {
            throw new InvalidArgumentException('Nom de réglage invalide : ' . $name);
        }
        $type = (string) ($data['type'] ?? 'text');
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Type de réglage inconnu : ' . $type);
        }
        $filters = array_values(array_map('strval', (array) ($data['filters'] ?? [])));
        foreach ($filters as $filter) {
            if (!in_array($filter, self::FILTERS, true)) {
                throw new InvalidArgumentException('Filtre de réglage inconnu : ' . $filter);
            }
        }
        $pattern = isset($data['pattern']) && $data['pattern'] !== '' ? (string) $data['pattern'] : null;
        if ($pattern !== null && @preg_match($pattern, '') === false) {
            throw new InvalidArgumentException('Motif de réglage invalide : ' . $name);
        }
        $options = $data['options'] ?? [];
        $options = is_string($options) ? $options : array_values(array_map('strval', (array) $options));
        if (in_array($type, ['choice', 'choices'], true) && $options === []) {
            throw new InvalidArgumentException('Un réglage à choix doit déclarer ses options : ' . $name);
        }

        return new self(
            $name,
            (string) ($data['key'] ?? $name),
            $type,
            $data['default'] ?? ($type === 'toggle' ? false : ($type === 'number' ? 0 : '')),
            $options,
            isset($data['min']) ? (int) $data['min'] : null,
            isset($data['max']) ? (int) $data['max'] : null,
            isset($data['maxlength']) ? (int) $data['maxlength'] : null,
            $pattern,
            (bool) ($data['required'] ?? false),
            (bool) ($data['advanced'] ?? false),
            (string) ($data['panel'] ?? ''),
            $filters,
            (bool) ($data['wide'] ?? in_array($type, ['textarea', 'image', 'page'], true)),
            max(2, (int) ($data['rows'] ?? 3)),
            (string) ($data['placeholder'] ?? ''),
            (string) ($data['owner'] ?? ''),
            in_array((string) ($data['storage'] ?? 'bool'), ['bool', 'int'], true) ? (string) ($data['storage'] ?? 'bool') : 'bool',
            (string) ($data['defaultlabel'] ?? ''),
        );
    }

    /**
     * Valeur à écrire dans le stockage : une case à cocher s'enregistre en booléen,
     * ou en 0/1 pour les modules qui l'ont toujours fait ainsi (storage="int").
     */
    public function storedValue(string|int|bool $value): string|int|bool
    {
        return $this->type === 'toggle' && $this->storage === 'int' ? ((bool) $value ? 1 : 0) : $value;
    }

    /**
     * Réglage déclaré dans le desc.xml d'un module (attributs bruts, tous textuels).
     *
     * @param array<string, string> $attributes
     */
    public static function fromManifest(array $attributes, string $panelId, string $owner): self
    {
        $type = (string) ($attributes['type'] ?? 'text');
        $list = static fn (string $value): array => $value === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $item): bool => $item !== ''));
        $default = $attributes['default'] ?? null;
        $data = [
            'name' => (string) ($attributes['name'] ?? ''),
            'key' => (string) ($attributes['key'] ?? ($attributes['name'] ?? '')),
            'type' => $type,
            'default' => $type === 'toggle' ? in_array((string) $default, ['1', 'true', 'yes'], true)
                : ($type === 'number' ? (int) $default : (string) ($default ?? '')),
            'options' => $list((string) ($attributes['options'] ?? '')),
            'filters' => $list((string) ($attributes['filters'] ?? '')),
            'panel' => $panelId,
            'owner' => $owner,
        ];
        foreach (['min', 'max', 'maxlength', 'rows', 'pattern', 'placeholder', 'storage', 'defaultlabel'] as $optional) {
            if (isset($attributes[$optional]) && $attributes[$optional] !== '') {
                $data[$optional] = $attributes[$optional];
            }
        }
        foreach (['required', 'advanced', 'wide'] as $flag) {
            if (isset($attributes[$flag])) {
                $data[$flag] = in_array($attributes[$flag], ['1', 'true', 'yes'], true);
            }
        }
        if ($data['key'] !== '' && preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $data['key']) !== 1) {
            throw new InvalidArgumentException('Clé de stockage invalide : ' . $data['key']);
        }
        return self::fromArray($data);
    }

    /** Préfixe des clés de traduction : réglage du moteur, ou d'un module. */
    public function textKey(string $part): string
    {
        return 'setting_' . ($this->owner !== '' ? $this->owner . '_' : '') . $this->name . '_' . $part;
    }

    public function inputType(): string
    {
        return match ($this->type) {
            'email' => 'email',
            'url' => 'url',
            'number' => 'number',
            default => 'text',
        };
    }
}
