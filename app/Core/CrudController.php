<?php
declare(strict_types=1);

namespace App\Core;

/**
 * CrudController — socle CRUD génériques pour les référentiels.
 *
 * Un contrôleur concret déclare une carte de ressources. Chaque ressource
 * décrit sa table, ses jointures, ses colonnes exposées, ses champs
 * modifiables et ses règles de validation. Aucune requête n'est construite
 * à partir d'une entrée utilisateur non validée : la liste blanche
 * `fillable` et les identifiants vérifiés via `assertIdentifier` protègent
 * contre l'injection et l'affectation de masse.
 */
abstract class CrudController extends Controller
{
    /** @var array<string,array<int,string>> Colonnes obligatoires déduites du schéma */
    private static array $schemaRequiredCache = [];

    /** @var array<string,array<int,string>> Colonnes NOT NULL (avec ou sans défaut) */
    private static array $notNullCache = [];

    /** @return array<string,array<string,mixed>> */
    abstract protected function resources(): array;

    /**
     * Colonnes NOT NULL sans valeur par défaut, déduites du schéma réel.
     *
     * La liste `fillable` reste la référence, mais les champs que la base
     * refuse d'omettre sont marqués obligatoires automatiquement : l'API ne
     * peut donc pas produire d'erreur SQL 1364 sur une création.
     *
     * @param array<int,string> $fillable
     * @return array<int,string>
     */
    private function schemaRequiredColumns(string $table, array $fillable): array
    {
        if (!isset(self::$schemaRequiredCache[$table])) {
            $rows = Database::select(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t
                   AND IS_NULLABLE = 'NO' AND COLUMN_DEFAULT IS NULL
                   AND EXTRA NOT LIKE '%auto_increment%'",
                [':t' => $table]
            );
            self::$schemaRequiredCache[$table] = array_column($rows, 'COLUMN_NAME');
        }

        return array_values(array_intersect($fillable, self::$schemaRequiredCache[$table]));
    }

    /**
     * Colonnes NOT NULL d'une table, quelle que soit leur valeur par défaut.
     *
     * Un champ facultatif laissé vide par le formulaire arrive en `null`.
     * Écrire ce `null` dans une colonne NOT NULL (même avec défaut) échoue
     * en SQL : la valeur est donc ignorée. À la création, le défaut de la
     * base s'applique ; en mise à jour, la valeur existante est conservée.
     *
     * @return array<int,string>
     */
    private function notNullColumns(string $table): array
    {
        if (!isset(self::$notNullCache[$table])) {
            $rows = Database::select(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t
                   AND IS_NULLABLE = 'NO'",
                [':t' => $table]
            );
            self::$notNullCache[$table] = array_column($rows, 'COLUMN_NAME');
        }

        return self::$notNullCache[$table];
    }

    /**
     * Déduit la ressource demandée depuis le chemin de la requête.
     *
     * Les routes du catalogue sont déclarées une à une afin que chaque
     * ressource porte sa propre permission RBAC ; la ressource n'est donc pas
     * un paramètre d'URL mais le troisième segment du chemin
     * (/api/catalog/{resource}[/{id}]).
     */
    protected function resourceFromPath(Request $request): string
    {
        $segments = explode('/', trim($request->path(), '/'));
        return (string) ($segments[2] ?? '');
    }

    /** Déduit l'identifiant demandé depuis le chemin, s'il est présent. */
    protected function idFromPath(Request $request): string
    {
        $segments = explode('/', trim($request->path(), '/'));
        return (string) ($segments[3] ?? '');
    }

    /** Résout la configuration d'une ressource ou lève une erreur 404. */
    protected function resource(string $name): array
    {
        $map = $this->resources();
        if (!isset($map[$name])) {
            throw new \RuntimeException("Ressource inconnue : {$name}");
        }

        $cfg = $map[$name];
        $cfg['key'] = $name;
        $cfg['table'] = Database::assertIdentifier($cfg['table']);
        $cfg['alias'] = Database::assertIdentifier($cfg['alias'] ?? $cfg['table'][0]);
        $cfg['columns'] = $cfg['columns'] ?? ['*'];
        $cfg['joins'] = $cfg['joins'] ?? '';
        $cfg['search'] = $cfg['search'] ?? [];
        $cfg['filters'] = $cfg['filters'] ?? [];
        $cfg['fillable'] = $cfg['fillable'] ?? [];
        $cfg['required'] = array_values(array_unique(array_merge(
            $cfg['required'] ?? [],
            $this->schemaRequiredColumns($cfg['table'], $cfg['fillable'])
        )));
        $cfg['numeric'] = $cfg['numeric'] ?? [];
        $cfg['boolean'] = $cfg['boolean'] ?? [];
        $cfg['labels'] = $cfg['labels'] ?? [];
        $cfg['events'] = $cfg['events'] ?? [];
        $cfg['order'] = $cfg['order'] ?? ($cfg['alias'] . '.id DESC');
        $cfg['label_column'] = $cfg['label_column'] ?? 'name';
        $cfg['module'] = $cfg['module'] ?? 'CATALOG';

        return $cfg;
    }

    /** Colonnes de sélection préfixées et contrôlées. */
    private function selectList(array $cfg): string
    {
        $alias = $cfg['alias'];
        return implode(', ', array_map(
            static fn (string $column): string => str_contains($column, '.')
                ? $column
                : $alias . '.' . Database::assertIdentifier($column),
            $cfg['columns']
        ));
    }

    /** Construit la clause WHERE (filtres + recherche) et ses paramètres. */
    private function buildWhere(array $cfg, Request $request): array
    {
        $alias = $cfg['alias'];
        $where = ['1=1'];
        $params = [];

        if (!empty($cfg['soft_delete'])) {
            $where[] = "{$alias}.deleted_at IS NULL";
        }

        foreach ($cfg['filters'] as $key => $column) {
            $value = $request->query($key);
            if ($value === null || $value === '') {
                continue;
            }
            if ($value === 'true' || $value === '1') {
                $value = 1;
            } elseif ($value === 'false' || $value === '0') {
                $value = 0;
            }
            $where[] = "{$column} = :f_{$key}";
            $params[":f_{$key}"] = $value;
        }

        $search = $request->query('search');
        if (is_string($search) && trim($search) !== '' && $cfg['search'] !== []) {
            $or = [];
            foreach ($cfg['search'] as $i => $column) {
                $or[] = "{$column} LIKE :s_{$i}";
                $params[":s_{$i}"] = '%' . trim($search) . '%';
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }

        return [implode(' AND ', $where), $params];
    }

    /** GET /api/catalog/{resource} */
    public function index(Request $request): Response
    {
        return $this->listResource($request, $this->resourceFromPath($request));
    }

    /**
     * Liste paginée d'une ressource désignée par son nom.
     *
     * Point d'entrée réutilisé par les pages HTML du référentiel : leurs URL
     * (/lots, /zones…) ne portent pas la ressource en troisième segment, donc
     * index() ne peut pas la déduire du chemin. Filtres, recherche, tri et
     * pagination sont ceux de l'API : une seule requête sert les deux niveaux.
     */
    public function listResource(Request $request, string $name): Response
    {
        $cfg = $this->resource($name);
        [$where, $params] = $this->buildWhere($cfg, $request);

        $page     = $this->page($request);
        $perPage  = $this->perPage($request);
        $offset   = ($page - 1) * $perPage;

        $base = "FROM {$cfg['table']} {$cfg['alias']} {$cfg['joins']} WHERE {$where}";

        $total = Database::scalar("SELECT COUNT(*) {$base}", $params);
        $rows  = Database::select(
            "SELECT {$this->selectList($cfg)} {$base} ORDER BY {$cfg['order']} LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return Response::paginated([
            'data' => $rows,
            'meta' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => (int) $total,
                'total_pages' => $perPage > 0 ? (int) ceil((int) $total / $perPage) : 0,
            ],
        ]);
    }

    /** GET /api/catalog/{resource}/{id} */
    public function show(Request $request): Response
    {
        $resource = $this->resourceFromPath($request);
        $id       = $this->idFromPath($request);
        $cfg = $this->resource($resource);
        $pk  = Database::assertIdentifier($cfg['primary'] ?? 'id');

        $row = Database::selectOne(
            "SELECT {$this->selectList($cfg)}
             FROM {$cfg['table']} {$cfg['alias']} {$cfg['joins']}
             WHERE {$cfg['alias']}.{$pk} = :id",
            [':id' => $id]
        );

        if ($row === null) {
            return Response::notFound('Enregistrement introuvable.');
        }

        return Response::success($row);
    }

    /** POST /api/catalog/{resource} */
    public function store(Request $request): Response
    {
        $resource = $this->resourceFromPath($request);
        $cfg = $this->resource($resource);

        [$ok, $data] = $this->validatedInput($request, $cfg, true);
        if (!$ok) {
            return $data;
        }

        if ($data === []) {
            return Response::error('EMPTY_PAYLOAD', 'Aucun champ exploitable fourni.', 422);
        }

        try {
            $id = Database::insert($cfg['table'], $data);
        } catch (\PDOException $e) {
            return $this->databaseErrorResponse($e, $cfg);
        }

        $this->auditCreate(
            $cfg['module'],
            $resource,
            $id,
            (string) ($data[$cfg['label_column']] ?? "#{$id}"),
            $data
        );

        $this->emitDomainEvent($cfg, 'created', $resource, $id, $data);

        return Response::created(['id' => $id], 'Enregistrement créé avec succès.');
    }

    /** PUT /api/catalog/{resource}/{id} */
    public function update(Request $request): Response
    {
        $resource = $this->resourceFromPath($request);
        $id       = $this->idFromPath($request);
        $cfg = $this->resource($resource);
        $pk  = Database::assertIdentifier($cfg['primary'] ?? 'id');

        $before = Database::selectOne(
            "SELECT * FROM {$cfg['table']} WHERE {$pk} = :id",
            [':id' => $id]
        );

        if ($before === null) {
            return Response::notFound('Enregistrement introuvable.');
        }

        [$ok, $data] = $this->validatedInput($request, $cfg, false);
        if (!$ok) {
            return $data;
        }

        if ($data === []) {
            return Response::error('EMPTY_PAYLOAD', 'Aucun champ exploitable fourni.', 422);
        }

        try {
            Database::update($cfg['table'], $data, "{$pk} = :id", [':id' => $id]);
        } catch (\PDOException $e) {
            return $this->databaseErrorResponse($e, $cfg);
        }

        $this->auditUpdate(
            $cfg['module'],
            $resource,
            (int) $id,
            (string) ($before[$cfg['label_column']] ?? "#{$id}"),
            $before,
            $data
        );

        $this->emitDomainEvent($cfg, 'updated', $resource, (int) $id, $data);

        return Response::success(['id' => (int) $id], 'Enregistrement mis à jour.');
    }

    /** DELETE /api/catalog/{resource}/{id} */
    public function destroy(Request $request): Response
    {
        $resource = $this->resourceFromPath($request);
        $id       = $this->idFromPath($request);
        $cfg = $this->resource($resource);
        $pk  = Database::assertIdentifier($cfg['primary'] ?? 'id');

        $row = Database::selectOne("SELECT * FROM {$cfg['table']} WHERE {$pk} = :id", [':id' => $id]);
        if ($row === null) {
            return Response::notFound('Enregistrement introuvable.');
        }

        if (!empty($cfg['soft_delete'])) {
            Database::update(
                $cfg['table'],
                ['deleted_at' => now()],
                "{$pk} = :id",
                [':id' => $id]
            );
        } else {
            try {
                Database::delete($cfg['table'], "{$pk} = :id", [':id' => $id]);
            } catch (\PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    return Response::conflict(
                        "Suppression impossible : cet enregistrement est référencé par d'autres données."
                    );
                }
                throw $e;
            }
        }

        $this->auditDelete(
            $cfg['module'],
            $resource,
            (int) $id,
            (string) ($row[$cfg['label_column']] ?? "#{$id}"),
            $row
        );

        $this->emitDomainEvent($cfg, 'deleted', $resource, (int) $id, ['id' => (int) $id], 'WARNING');

        return Response::success(['id' => (int) $id], 'Enregistrement supprimé.');
    }

    /**
     * Transforme une violation de contrainte SQL en réponse 422 lisible.
     *
     * Une erreur utilisateur courante (champ obligatoire manquant, valeur
     * hors domaine, référence inexistante) ne doit jamais remonter en 500.
     */
    private function databaseErrorResponse(\PDOException $e, array $cfg): Response
    {
        $code = (string) $e->getCode();
        $message = $e->getMessage();

        if ($code === '23000' || str_contains($message, '1452')) {
            return Response::validation(['reference' => [
                'Référence invalide : la valeur fournie pointe vers un enregistrement inexistant ou déjà utilisé.',
            ]]);
        }

        if (str_contains($message, '1364')) {
            preg_match("/Field '([^']+)'/i", $message, $m);
            $field = $m[1] ?? 'champ';
            return Response::validation([$field => ["Le champ « {$field} » est obligatoire."]]);
        }

        if (str_contains($message, '1406') || str_contains($message, '1265') || str_contains($message, '1292')) {
            return Response::validation(['valeur' => [
                'Une des valeurs fournies est trop longue ou dans un format inattendu pour la colonne ciblée.',
            ]]);
        }

        throw $e;
    }

    /**
     * Publie l'événement métier déclaré pour la ressource, s'il existe.
     *
     * Seuls les types référencés dans le catalogue d'événements sont émis :
     * une ressource sans événement déclaré ne pollue pas le flux. La signature
     * attendue par EventBus est respectée (type, charge utile, agrégat, id).
     *
     * @param array<string,mixed> $payload
     */
    private function emitDomainEvent(array $cfg, string $action, string $resource, int $id, array $payload, string $severity = 'INFO'): void
    {
        $type = $cfg['events'][$action] ?? null;
        if (!is_string($type) || $type === '' || !in_array($type, EventBus::CATALOG, true)) {
            return;
        }

        EventBus::emit($type, $payload + ['id' => $id, 'ressource' => $resource], $resource, $id, $severity);
    }

    /**
     * Valide et filtre l'entrée utilisateur sur la liste blanche `fillable`.
     *
     * @return array{0:bool,1:mixed}
     */
    private function validatedInput(Request $request, array $cfg, bool $isCreate = true): array
    {
        $rules = [];
        foreach ($cfg['fillable'] as $field) {
            // À la création, les champs obligatoires du schéma le sont aussi.
            // En mise à jour, tous les champs restent facultatifs : une requête
            // partielle ne doit jamais écraser les valeurs existantes par null.
            if ($isCreate && in_array($field, $cfg['required'], true)) {
                $rules[$field] = 'required';
            } elseif (in_array($field, $cfg['numeric'], true)) {
                $rules[$field] = 'sometimes|numeric';
            } elseif (in_array($field, $cfg['boolean'], true)) {
                $rules[$field] = 'sometimes|boolean';
            } else {
                $rules[$field] = 'sometimes|string|max:5000';
            }
        }

        $validator = Validator::make($request->all(), $rules, $cfg['labels']);

        if ($validator->fails()) {
            return [false, Response::validation($validator->errors())];
        }

        $data = [];
        $notNull = $this->notNullColumns($cfg['table']);
        foreach ($validator->validated() as $field => $value) {
            if (is_array($value)) {
                continue; // les structures imbriquées ne sont jamais écrites en masse
            }
            if ($value === '') {
                $value = null;
            }
            if ($value === null && in_array($field, $notNull, true)) {
                continue; // laisse jouer le défaut SQL ou conserve la valeur existante
            }
            if (in_array($field, $cfg['boolean'], true) && $value !== null) {
                $value = (int) (bool) $value;
            }
            $data[$field] = $value;
        }

        return [true, $data];
    }
}
