# Documentation sqlcmd.php et sqlcmd_pg.php

## Présentation

`sqlcmd.php` (MySQL) et `sqlcmd_pg.php` (PostgreSQL) offrent la même API : on construit des `INSERT` et des `UPDATE` champ par champ, puis on les exécute à travers une couche de connexion commune. Changer de base revient à inclure l'autre fichier et à changer de classe de connexion.

Chaque fichier contient :

| Élément | Rôle | MySQL (`sqlcmd.php`) | PostgreSQL (`sqlcmd_pg.php`) |
| --- | --- | --- | --- |
| `sqlCmd` | Construit les requêtes `INSERT` / `UPDATE` | identique | identique, avec paramètres `$1, $2…` et `RETURNING` |
| `sqlInterface` | Contrat de la couche de connexion | `interface_mysql` | `interface_pgsql` |
| `sqlResult` | Contrat d'un résultat objet | `mysqlResult` | `pgsqlResult` |

**Prérequis**

- PHP 8 ou plus récent.
- MySQL : extension `mysqli` avec le pilote `mysqlnd`, nécessaire à `mysqli_stmt_get_result()` pour les requêtes préparées.
- PostgreSQL : extension `pgsql`.
- N'inclure **qu'un seul** des deux fichiers par script : ils déclarent les mêmes noms (`sqlCmd`, `sqlInterface`, `sqlResult`), et inclure les deux provoque une erreur fatale.

## Démarrage rapide

On se connecte, on remplit un `sqlCmd`, on génère la requête, puis on l'exécute avec `sql_query_cmd()`.

**MySQL**

```php
require 'sqlcmd.php';

$db = new interface_mysql();
$db->sql_connect('localhost', 'user', 'secret', 'mabase');

$cmd = new sqlCmd();
$cmd->AddP('nom', $nom, 's');
$cmd->AddP('age', $age, 'i');
$cmd->Add('cree_le', 'NOW()', 'l');
$cmd->MakeInsertQuery('clients');
// INSERT INTO clients (nom,age,cree_le) VALUES (?,?,NOW())

if ($db->sql_query_cmd($cmd)) {
    $id = $db->sql_insert_id();
}

$res = $db->sql_query('SELECT * FROM clients WHERE id = ?', [$id], 'i');
while ($row = $db->sql_fetch_assoc($res)) {
    echo $row['nom'];
}
```

**PostgreSQL**

```php
require 'sqlcmd_pg.php';

$db = new interface_pgsql();
$db->sql_connect('localhost', 'user', 'secret', 'mabase'); // port 5432 par défaut

$cmd = new sqlCmd();
$cmd->AddP('nom', $nom, 's');
$cmd->AddP('age', $age, 'i');
$cmd->MakeInsertQuery('clients', 'id');
// INSERT INTO clients (nom,age) VALUES ($1,$2) RETURNING id

$res = $db->sql_query_cmd($cmd);
$id = $db->sql_fetch_result($res, 0, 'id');

$res = $db->sql_query('SELECT * FROM clients WHERE id = $1', [$id], 'i');
```

## Référence de la classe sqlCmd

`sqlCmd` accumule des couples champ / valeur, puis génère un `INSERT` ou un `UPDATE`. Les méthodes `Add*` renvoient l'index du champ ajouté (0, 1, 2…).

| Méthode | Paramètres | Retour | Rôle |
| --- | --- | --- | --- |
| `Add($tuple, $valeur, $type = "")` | nom de colonne, valeur, type `s` `n` `d` `b` `l` (vide = `n` si numérique, sinon `s`) | `int` index | Ajoute une valeur **écrite dans le SQL**, formatée selon son type |
| `AddNull($tuple)` | nom de colonne | `int` index | Ajoute `colonne=null` |
| `AddP($tuple, $valeur, $type = "s")` | nom de colonne, valeur, type `s` `i` `d` `b` | `int` index | Ajoute un **paramètre préparé** (`?` ou `$n`). Type inconnu : `InvalidArgumentException` |
| `MakeInsertQuery($table)` (MySQL) / `MakeInsertQuery($table, $returning = "")` (PostgreSQL) | table ; colonnes du `RETURNING` | `string` SQL | Génère l'`INSERT` et le mémorise |
| `MakeUpdateQuery($table, $sqlwhere)` | table, clause `WHERE` sans le mot-clé | `string` SQL | Génère l'`UPDATE` et le mémorise |
| `GetSQL()` | — | `string` | Dernière requête générée |
| `GetParams()` | — | `array` | Valeurs des champs `AddP`, dans l'ordre d'ajout |
| `GetParamTypes()` | — | `string` | Types des champs `AddP`, ex. `"sis"` |
| `IsPrepared()` | — | `bool` | `true` si au moins un champ vient de `AddP` |
| `Clear()` | — | — | Vide tout pour réutiliser l'objet |

**Types de `Add()` (valeur écrite dans le SQL)**

| Type | Sens | Formatage | Valeur vide |
| --- | --- | --- | --- |
| `s` | chaîne (défaut) | entre `'…'`, apostrophes doublées | `''` |
| `n` | nombre | apostrophes retirées, virgule → point | `null` (aussi si non numérique ou `NaN`) |
| `d` | date | apostrophes retirées, puis entre `'…'` | `null` |
| `b` | booléen | `t`, `oui`, `on`, `true`, `1` → `TRUE`, le reste → `FALSE` | `null` |
| `l` | littéral SQL | écrit tel quel (`NOW()`, `col + 1`…) | — |

Exemple d'`UPDATE` :

```php
$cmd->Clear();
$cmd->AddP('email', $email, 's');
$cmd->Add('modifie_le', 'NOW()', 'l');
$cmd->MakeUpdateQuery('clients', 'id = ' . (int)$id);
$db->sql_query_cmd($cmd);
```

## Requêtes préparées et paramètres

Utilisez `AddP()` pour toute valeur venant de l'utilisateur : la valeur part séparément du SQL, ce qui évite les injections. `Add()` et `AddP()` peuvent être mélangés dans la même commande.

**Types de `AddP()`**

| Type | Sens | MySQL | PostgreSQL |
| --- | --- | --- | --- |
| `s` | chaîne (défaut) | transmis à `mysqli_stmt_bind_param` | valeur envoyée telle quelle, le serveur déduit le type |
| `i` | entier | idem | idem |
| `d` | nombre décimal (double) | idem | idem |
| `b` | blob | idem | encodé par `pg_escape_bytea` (colonne `bytea`) |

Pour PostgreSQL, une valeur PHP `null` est envoyée comme `NULL` et un booléen PHP comme `t` / `f`.

**Exécuter une requête libre**

`sql_query($query, $params = [], $types = null)` exécute n'importe quel SQL. Sans `$params` ni `$types`, la requête est envoyée directement. Sinon elle est préparée ; sans `$types`, toutes les valeurs sont passées en `"s"`. `strlen($types)` doit égaler `count($params)`, faute de quoi la méthode renvoie `false`.

|  | MySQL | PostgreSQL |
| --- | --- | --- |
| Marqueur de paramètre | `?` | `$1`, `$2`… |
| Exemple | `sql_query('SELECT * FROM t WHERE a = ? AND b = ?', [$a, $b], 'is')` | `sql_query('SELECT * FROM t WHERE a = $1 AND b = $2', [$a, $b], 'is')` |

En PHP, écrivez la requête PostgreSQL entre apostrophes simples : entre guillemets doubles, `$1` serait interprété comme une variable.

`sql_query_cmd($cmd)` est un raccourci pour `sql_query($cmd->GetSQL(), $cmd->GetParams(), $cmd->GetParamTypes())`.

## Résultats

Un résultat se lit de deux façons : en passant le résultat brut aux méthodes de la connexion, ou par un objet `sqlResult` obtenu avec `sql_result($query)`.

**Ce que renvoie `sql_query()` / `sql_query_cmd()`**

| Cas | MySQL | PostgreSQL |
| --- | --- | --- |
| `SELECT` (ou `INSERT … RETURNING`) | `mysqli_result` | `PgSql\Result` |
| Écriture sans lignes renvoyées | `true` | `true` (le résultat est libéré automatiquement) |
| Échec | `false` | `false` |

**Lecture par la connexion** (`$db->méthode($result, …)`)

| Méthode | Retour |
| --- | --- |
| `sql_num_rows($result)` | nombre de lignes |
| `sql_num_fields($result)` | nombre de colonnes |
| `sql_fetch_assoc($result, $r = null)` | ligne suivante en tableau associatif ; `$r` = numéro de ligne à lire |
| `sql_fetch_array($result, $r = null)` | idem, indices numériques et noms |
| `sql_fetch_result($result, $r, $field)` | une seule valeur : ligne `$r`, colonne `$field` |
| `sql_fetch_all($result)` | toutes les lignes en tableaux associatifs |
| `sql_free_result($result)` | libère la mémoire |

**Lecture par objet** : `sql_result($query)` exécute une requête **non préparée** et renvoie un `mysqlResult` / `pgsqlResult`, ou `false`. L'objet offre les mêmes méthodes sans le paramètre `$result` : `sql_num_rows()`, `sql_fetch_array($r = null)`, `sql_fetch_assoc($r = null)`, `sql_fetch_all()`, `sql_num_fields()`, `sql_free_result()`. Il n'a pas de `sql_fetch_result`.

```php
$res = $db->sql_result('SELECT id, nom FROM clients ORDER BY nom');
foreach ($res->sql_fetch_all() as $row) {
    echo $row['id'], ' ', $row['nom'];
}
$res->sql_free_result();
```

`sql_fetch_all()` renvoie un tableau vide quand il n'y a aucune ligne, sur les deux bases.

## Connexion et transactions

`interface_mysql` et `interface_pgsql` implémentent toutes deux `sqlInterface`. La connexion ouverte est stockée dans la propriété publique `$dbLink`.

| Méthode | MySQL (`interface_mysql`) | PostgreSQL (`interface_pgsql`) |
| --- | --- | --- |
| `sql_connect($host, $user, $password, $database)` | `mysqli_connect`, jeu de caractères `utf8` | `pg_connect`, 5ᵉ paramètre `$port = 5432`, encodage `UTF8` |
| `sql_error()` | `mysqli_error` | `pg_last_error` |
| `sql_close()` | ferme et remet `$dbLink` à `null` | idem |
| `sql_start_transaction()` | `mysqli_begin_transaction` | `START TRANSACTION` |
| `sql_commit()` / `sql_rollback()` | `mysqli_commit` / `mysqli_rollback` | `COMMIT` / `ROLLBACK` |
| `sql_insert_id()` | `mysqli_insert_id` | `SELECT lastval()` |

Pour récupérer un identifiant généré sous PostgreSQL, préférez `MakeInsertQuery($table, 'id')` (clause `RETURNING`) à `sql_insert_id()` : `lastval()` renvoie la dernière séquence utilisée dans la session, pas forcément celle de la table.

```php
$db->sql_start_transaction();
if ($db->sql_query_cmd($cmd1) && $db->sql_query_cmd($cmd2)) {
    $db->sql_commit();
} else {
    $err = $db->sql_error();
    $db->sql_rollback();
}
```

## Différences et points d'attention

Le code appelant reste le même d'une base à l'autre, sauf pour les marqueurs de paramètres et la récupération des identifiants.

| Sujet | MySQL | PostgreSQL |
| --- | --- | --- |
| Marqueurs dans le SQL | `?` | `$1`, `$2`… |
| `MakeInsertQuery` | `($table)` | `($table, $returning = "")` |
| `sql_connect` | 4 paramètres | 5ᵉ paramètre `$port = 5432` |
| Identifiant généré | `sql_insert_id()` | `RETURNING`, à défaut `lastval()` |
| Type `b` de `AddP` | blob | `bytea`, encodé automatiquement |
| Erreurs (PHP ≥ 8.1) | retour `false` : `sql_connect()` désactive les exceptions de `mysqli` | avertissement PHP et retour `false` |

**Points d'attention**

- **Mêmes lettres, sens différents.** Dans `Add()`, `d` = date et `b` = booléen ; dans `AddP()`, `d` = double et `b` = blob.
- **Injection SQL.** `Add()` écrit la valeur dans le SQL. Sous MySQL, une chaîne se terminant par `\` casse la requête, car les antislashs ne sont pas échappés. Utilisez `AddP()` pour toute donnée saisie.
- **Clause `WHERE` et noms de colonnes.** Ils sont copiés tels quels dans le SQL et ne peuvent pas recevoir de paramètre préparé. Ne construisez le `WHERE` qu'avec des valeurs sûres, par exemple `'id = ' . (int)$id`.
- **Exceptions mysqli.** Depuis PHP 8.1, `mysqli` lève des exceptions par défaut ; `sql_connect()` appelle donc `mysqli_report(MYSQLI_REPORT_OFF)` pour que les méthodes renvoient `false` en cas d'échec ; le message se lit avec `sql_error()`. Ce réglage vaut pour tout le script, y compris pour d'autres connexions `mysqli`.
- **Jeu de caractères MySQL.** `utf8` correspond à `utf8mb3`, qui ne stocke pas les emojis ; `utf8mb4` est à privilégier.
- **`sql_result()`** n'accepte pas de paramètres préparés.
- **Propriétés inutilisées.** `$m_params` et `$m_param_types` sont déclarées mais jamais lues.
