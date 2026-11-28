# Documentation cors2.php

## Présentation

`cors2.php` fournit une seule fonction, `cors()`, à appeler en tête d'un point d'API PHP. Elle envoie les en-têtes CORS, répond seule aux requêtes de pré-vol `OPTIONS`, et renvoie les données reçues sous forme de tableau.

```php
function cors(string|array $origines = '*'): array
```

| Paramètre | Valeur | Effet |
| --- | --- | --- |
| `$origines` | `'*'` ou `['*']` (défaut) | toutes les origines : `Access-Control-Allow-Origin: *` |
| `$origines` | liste, ex. `['https://app.exemple.fr']` | seules ces origines reçoivent `Access-Control-Allow-Origin`, plus `Vary: Origin` |

Une origine s'écrit **schéma + hôte + port**, sans barre finale : `https://app.exemple.fr`, `http://localhost:5173`. La comparaison est exacte : `https://exemple.fr` n'autorise ni `https://www.exemple.fr` ni `http://exemple.fr`.

**Retour** : les données reçues (tableau vide si aucune). Pour `OPTIONS` ou un JSON invalide, la fonction termine le script et ne renvoie rien.

**Prérequis** : PHP 8.0 ou plus récent (types union, `str_contains`). Appeler `cors()` avant tout affichage, puisqu'elle envoie des en-têtes.

## Comportement selon la requête

Les en-têtes d'origine partent pour toutes les méthodes ; ce que renvoie la fonction dépend de la méthode et du `Content-Type`.

| Méthode | Content-Type de la requête | Réponse / retour |
| --- | --- | --- |
| `OPTIONS` | — | statut `204`, méthodes et en-têtes autorisés, cache 24 h ; **fin du script** |
| `GET` | — | renvoie `$_GET` |
| `POST` | formulaire (`x-www-form-urlencoded`, `multipart/form-data`) | renvoie `$_POST` |
| `POST`, `PUT`, `PATCH`, `DELETE` | `application/json` ou absent | renvoie le JSON décodé en tableau associatif |
| `PUT`, `PATCH`, `DELETE` | `x-www-form-urlencoded` | renvoie les champs du corps |
| toute méthode sauf `GET` | corps vide | renvoie `[]` |
| toute méthode sauf `GET` | JSON invalide, ou JSON qui n'est ni objet ni tableau | statut `400`, corps `{"erreur":"JSON invalide"}` ; **fin du script** |

Sauf pour `OPTIONS`, la fonction envoie `Content-Type: application/json` : la réponse de votre script est censée être du JSON.

**En-têtes envoyés au pré-vol**

| En-tête | Valeur |
| --- | --- |
| `Access-Control-Allow-Methods` | `GET, POST, PUT, PATCH, DELETE, OPTIONS` |
| `Access-Control-Allow-Headers` | `Content-Type, Authorization, X-Requested-With` |
| `Access-Control-Max-Age` | `86400` (24 h) |

## Exemples côté serveur

**Autoriser une liste d'origines**

```php
require 'cors2.php';

$postData = cors([
    'https://app.exemple.fr',
    'http://localhost:5173',   // serveur de développement
]);

echo json_encode(['recu' => $postData]);
```

**Autoriser toutes les origines** (API publique, sans cookie)

```php
require 'cors2.php';

$postData = cors();        // équivaut à cors('*')
```

**Liste dépendant de l'environnement**

```php
$origines = getenv('APP_ENV') === 'dev'
    ? '*'
    : ['https://app.exemple.fr'];

$postData = cors($origines);
```

**API complète : une ressource `clients`**

```php
require 'cors2.php';
require 'sqlcmd.php';

$data = cors(['https://app.exemple.fr']);

$db = new interface_mysql();
$db->sql_connect('localhost', 'user', 'secret', 'mabase');

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        $res = $db->sql_query('SELECT id, nom FROM clients WHERE id = ?', 'i', [(int)($data['id'] ?? 0)]);
        echo json_encode($db->sql_fetch_all($res));
        break;

    case 'POST':
        $cmd = new sqlCmd();
        $cmd->AddP('nom', $data['nom'] ?? '', 's');
        $cmd->MakeInsertQuery('clients');
        $db->sql_query_cmd($cmd);
        http_response_code(201);
        echo json_encode(['id' => $db->sql_insert_id()]);
        break;

    case 'DELETE':
        $db->sql_query('DELETE FROM clients WHERE id = ?', 'i', [(int)($data['id'] ?? 0)]);
        http_response_code(204);
        break;

    default:
        http_response_code(405);
        echo json_encode(['erreur' => 'Méthode non gérée']);
}
```

Pas besoin de traiter `OPTIONS` dans le `switch` : `cors()` y a déjà répondu et a terminé le script.

## Exemples côté client

Ces appels `fetch` visent l'API ci-dessus depuis `https://app.exemple.fr`. Le navigateur envoie seul l'en-tête `Origin` et, si besoin, la requête de pré-vol.

**GET avec paramètres** — dans le PHP, `$data` = `$_GET`

```javascript
const rep = await fetch('https://api.exemple.fr/clients.php?id=12');
const clients = await rep.json();
```

**POST JSON** — déclenche un pré-vol `OPTIONS`, `$data` = le JSON décodé

```javascript
const rep = await fetch('https://api.exemple.fr/clients.php', {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json',
        'Authorization': 'Bearer ' + jeton,
    },
    body: JSON.stringify({ nom: 'Dupont' }),
});
const { id } = await rep.json();
```

**Formulaire** — pas de pré-vol, `$data` = `$_POST`

```javascript
const form = document.querySelector('#client');
await fetch('https://api.exemple.fr/clients.php', {
    method: 'POST',
    body: new FormData(form),
});
```

**DELETE** — l'identifiant va dans le corps, pas dans l'URL

```javascript
await fetch('https://api.exemple.fr/clients.php', {
    method: 'DELETE',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ id: 12 }),
});
```

**Tester avec curl**

```bash
# pré-vol : doit renvoyer 204 et Access-Control-Allow-Origin
curl -i -X OPTIONS -H 'Origin: https://app.exemple.fr' https://api.exemple.fr/clients.php

# POST JSON
curl -i -H 'Origin: https://app.exemple.fr' -H 'Content-Type: application/json' \
     -d '{"nom":"Dupont"}' https://api.exemple.fr/clients.php
```

## Points d'attention et migration

**Points d'attention**

- **CORS n'est pas une sécurité côté serveur.** Une requête venant d'une origine refusée est quand même exécutée : seul le navigateur empêche le site appelant de lire la réponse. `curl` ou un autre serveur passent sans restriction. Protégez les actions sensibles par une authentification.
- **Pas de cookies.** La fonction n'envoie pas `Access-Control-Allow-Credentials`. Les requêtes `fetch` avec `credentials: 'include'` échouent ; passez plutôt un jeton dans l'en-tête `Authorization`.
- **Paramètres d'URL hors GET.** Pour `POST`, `PUT`, `PATCH` et `DELETE`, la fonction renvoie le corps, pas les paramètres d'URL. Lisez `$_GET` vous-même si vous en avez besoin.
- **En-têtes personnalisés.** Seuls `Content-Type`, `Authorization` et `X-Requested-With` sont autorisés. Un autre en-tête (par ex. `X-Api-Key`) fait échouer le pré-vol : ajoutez-le dans `cors2.php`.
- **Réponse JSON imposée.** Pour renvoyer autre chose (CSV, PDF…), redéfinissez `Content-Type` après l'appel à `cors()`.

**Migration depuis l'ancienne version**

Avant, inclure le fichier suffisait et remplissait la variable globale `$postData`. Il faut maintenant appeler la fonction.

| Avant | Maintenant |
| --- | --- |
| `require 'cors.php';` puis `$postData` | `require 'cors2.php';` `$postData = cors([...]);` |
| toute origine acceptée (origine renvoyée telle quelle) | liste explicite, ou `cors('*')` pour garder ce comportement |
| GET : `$_REQUEST` (peut contenir les cookies) | GET : `$_GET` |
| POST : JSON uniquement, `null` si invalide | JSON, formulaire, ou erreur `400` si JSON invalide |
| PUT / DELETE / PATCH : réponse bloquée par le navigateur | gérés comme POST |
