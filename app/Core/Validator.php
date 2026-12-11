<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Validator — validation des entrées utilisateur.
 *
 * Règles supportées :
 *   required, nullable, string, integer, numeric, boolean, email, url, date,
 *   min:N, max:N, size:N, in:a,b,c, same:field, regex:/.../,
 *   password_strength[,champ1,champ2],
 *   unique:table,column[,ignoreId], exists:table,column, arrayof
 */
final class Validator
{
    /** @var array<string,string[]> */
    private array $errors = [];

    /** @var array<string,mixed> */
    private array $validated = [];

    private function __construct(
        private readonly array $data,
        private readonly array $rules,
        private readonly array $labels
    ) {
    }

    public static function make(array $data, array $rules, array $labels = []): self
    {
        $validator = new self($data, $rules, $labels);
        $validator->run();
        return $validator;
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $rules = is_array($ruleString) ? $ruleString : explode('|', (string) $ruleString);
            $value = $this->data[$field] ?? null;
            $isNullable = in_array('nullable', $rules, true) || in_array('sometimes', $rules, true);

            // Champ absent et non requis : on ignore
            if ($value === null && ($isNullable || !in_array('required', $rules, true))) {
                if (array_key_exists($field, $this->data)) {
                    $this->validated[$field] = null;
                }
                continue;
            }

            foreach ($rules as $rule) {
                if ($rule === '' || $rule === 'nullable' || $rule === 'sometimes') {
                    continue;
                }
                $this->applyRule($field, $value, $rule);
                if (isset($this->errors[$field])) {
                    break; // on s'arrête à la première erreur du champ
                }
            }

            if (!isset($this->errors[$field])) {
                $this->validated[$field] = $value;
            }
        }
    }

    private function applyRule(string $field, mixed $value, string $rule): void
    {
        [$name, $parameter] = array_pad(explode(':', $rule, 2), 2, null);
        $label = $this->labels[$field] ?? $field;

        switch ($name) {
            case 'required':
                if ($value === null || $value === '' || $value === []) {
                    $this->addError($field, "Le champ « {$label} » est obligatoire.");
                }
                break;

            case 'string':
                if (!is_string($value) && !is_numeric($value)) {
                    $this->addError($field, "Le champ « {$label} » doit être une chaîne de caractères.");
                }
                break;

            case 'integer':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $this->addError($field, "Le champ « {$label} » doit être un nombre entier.");
                }
                break;

            case 'numeric':
                if (!is_numeric($value)) {
                    $this->addError($field, "Le champ « {$label} » doit être un nombre.");
                }
                break;

            case 'boolean':
                if (!in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true)) {
                    $this->addError($field, "Le champ « {$label} » doit être un booléen.");
                }
                break;

            case 'email':
                if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    $this->addError($field, "Le champ « {$label} » doit être une adresse e-mail valide.");
                }
                break;

            case 'url':
                if (filter_var($value, FILTER_VALIDATE_URL) === false) {
                    $this->addError($field, "Le champ « {$label} » doit être une URL valide.");
                }
                break;

            case 'date':
                if (strtotime((string) $value) === false) {
                    $this->addError($field, "Le champ « {$label} » doit être une date valide (AAAA-MM-JJ).");
                }
                break;

            case 'array':
                if (!is_array($value)) {
                    $this->addError($field, "Le champ « {$label} » doit être une liste.");
                }
                break;

            case 'min':
                $limit = (float) $parameter;
                if (is_numeric($value) && (float) $value < $limit) {
                    $this->addError($field, "Le champ « {$label} » doit être supérieur ou égal à {$limit}.");
                } elseif (is_string($value) && mb_strlen($value) < $limit) {
                    $this->addError($field, "Le champ « {$label} » doit contenir au moins " . (int) $limit . " caractères.");
                } elseif (is_array($value) && count($value) < $limit) {
                    $this->addError($field, "Le champ « {$label} » doit contenir au moins " . (int) $limit . " éléments.");
                }
                break;

            case 'max':
                $limit = (float) $parameter;
                if (is_numeric($value) && (float) $value > $limit) {
                    $this->addError($field, "Le champ « {$label} » ne peut pas dépasser {$limit}.");
                } elseif (is_string($value) && mb_strlen($value) > $limit) {
                    $this->addError($field, "Le champ « {$label} » ne peut pas dépasser " . (int) $limit . " caractères.");
                } elseif (is_array($value) && count($value) > $limit) {
                    $this->addError($field, "Le champ « {$label} » ne peut pas dépasser " . (int) $limit . " éléments.");
                }
                break;

            case 'in':
                $allowed = explode(',', (string) $parameter);
                if (!in_array((string) $value, $allowed, true)) {
                    $this->addError($field, "La valeur du champ « {$label} » n'est pas autorisée.");
                }
                break;

            case 'same':
                if (($this->data[$parameter] ?? null) !== $value) {
                    $this->addError($field, "Le champ « {$label} » doit être identique à « {$parameter} ».");
                }
                break;

            case 'regex':
                if (@preg_match((string) $parameter, (string) $value) !== 1) {
                    $this->addError($field, "Le format du champ « {$label} » est invalide.");
                }
                break;

            case 'password_strength':
                // Le paramètre liste les champs dont la valeur ne doit pas
                // apparaître dans le mot de passe (identifiant, e-mail…).
                $contexte = [];
                foreach ($parameter !== null ? explode(',', $parameter) : [] as $champ) {
                    $champ = trim($champ);
                    $element = $champ !== '' ? ($this->data[$champ] ?? null) : null;
                    if (!is_string($element) || $element === '') {
                        continue;
                    }
                    $contexte[] = $element;
                    if (str_contains($element, '@')) {
                        $contexte[] = explode('@', $element)[0];
                    }
                }
                $erreur = PasswordPolicy::check((string) $value, $contexte, $label);
                if ($erreur !== null) {
                    $this->addError($field, $erreur);
                }
                break;

            case 'unique':
                $this->checkUnique($field, $value, $parameter, $label);
                break;

            case 'exists':
                $this->checkExists($field, $value, $parameter, $label);
                break;
        }
    }

    private function checkUnique(string $field, mixed $value, ?string $parameter, string $label): void
    {
        if ($parameter === null) {
            return;
        }
        [$table, $column] = array_pad(explode(',', $parameter), 2, 'id');
        $ignoreId = explode(',', $parameter)[2] ?? null;

        $table  = Database::assertIdentifier(trim($table));
        $column = Database::assertIdentifier(trim($column));

        $sql    = "SELECT COUNT(*) FROM {$table} WHERE {$column} = :value";
        $params = [':value' => $value];

        if ($ignoreId !== null && $ignoreId !== '' && ctype_digit((string) $ignoreId)) {
            $sql .= ' AND id <> :ignore';
            $params[':ignore'] = (int) $ignoreId;
        }

        if ((int) Database::scalar($sql, $params) > 0) {
            $this->addError($field, "La valeur du champ « {$label} » est déjà utilisée.");
        }
    }

    private function checkExists(string $field, mixed $value, ?string $parameter, string $label): void
    {
        if ($parameter === null || $value === null || $value === '') {
            return;
        }
        [$table, $column] = array_pad(explode(',', $parameter), 2, 'id');

        $table  = Database::assertIdentifier(trim($table));
        $column = Database::assertIdentifier(trim($column));

        if ((int) Database::scalar("SELECT COUNT(*) FROM {$table} WHERE {$column} = :value", [':value' => $value]) === 0) {
            $this->addError($field, "La référence indiquée pour « {$label} » n'existe pas.");
        }
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): string
    {
        foreach ($this->errors as $messages) {
            return $messages[0];
        }
        return 'Données invalides.';
    }

    /** Retourne uniquement les champs ayant passé la validation. */
    public function validated(): array
    {
        return $this->validated;
    }

    /** Échappe les chaînes destinées à l'affichage (anti-XSS en sortie). */
    public static function sanitizeString(mixed $value, int $maxLength = 500): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim(strip_tags((string) $value));
        return $value === '' ? null : mb_substr($value, 0, $maxLength);
    }
}
