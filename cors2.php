<?php

/**
 * Gère les en-têtes CORS et renvoie les données reçues (PHP 7.4 et plus).
 *
 * Usage :
 *   require 'cors2.php';
 *   $postData = cors(['https://app.exemple.fr', 'http://localhost:5173']);
 *   $postData = cors('*'); // toutes les origines
 *
 * - OPTIONS (pré-vol) : répond 204 et termine le script.
 * - GET : renvoie $_GET.
 * - Autres méthodes : renvoie le corps JSON décodé, ou les champs du formulaire.
 *   Un JSON invalide termine le script avec une erreur 400.
 *
 * @param string|array $origines '*' pour toutes les origines, sinon la liste
 *                               des origines autorisées (schéma + hôte + port).
 * @return array Données reçues (tableau vide si aucune).
 */
function cors($origines = '*'): array
{
    $methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $origine = $_SERVER['HTTP_ORIGIN'] ?? '';

    $toutes = $origines === '*' || (is_array($origines) && in_array('*', $origines, true));

    if ($toutes) {
        header('Access-Control-Allow-Origin: *');
    } else {
        // la réponse dépend de l'origine : indispensable pour les caches
        header('Vary: Origin');
        if ($origine !== '' && in_array($origine, (array)$origines, true)) {
            header('Access-Control-Allow-Origin: ' . $origine);
        }
    }

    if ($methode === 'OPTIONS') {
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        header('Access-Control-Max-Age: 86400');
        http_response_code(204);
        exit;
    }

    header('Content-Type: application/json');

    if ($methode === 'GET') {
        return $_GET;
    }

    $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');

    // formulaire classique envoyé en POST : PHP a déjà rempli $_POST
    if ($methode === 'POST' && $contentType !== '' && strpos($contentType, 'json') === false) {
        return $_POST;
    }

    $corps = file_get_contents('php://input');
    if ($corps === false || trim($corps) === '') {
        return array();
    }

    // formulaire envoyé en PUT / PATCH / DELETE
    if (strpos($contentType, 'application/x-www-form-urlencoded') !== false) {
        parse_str($corps, $donnees);
        return $donnees;
    }

    $donnees = json_decode($corps, true);
    if (!is_array($donnees)) {
        http_response_code(400);
        echo json_encode(array('erreur' => 'JSON invalide'));
        exit;
    }
    return $donnees;
}
