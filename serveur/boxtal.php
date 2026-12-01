<?php
declare(strict_types=1);






require __DIR__ . '/lib/espace.php';

$chemin = trim((string) ($_GET['chemin'] ?? ''), '/');
$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ("$methode $chemin" !== 'POST evenement') refus('inconnu', 404);
    $corps = (string) file_get_contents('php://input', false, null, 0, 200000);
    $code = boxtal_evenement($corps, (string) ($_SERVER['HTTP_X_BXT_SIGNATURE'] ?? ''));
    if ($code !== 200) refus($code === 401 ? 'signature' : 'illisible', $code);
    repondre(['ok' => true]);
} catch (Throwable $e) {
    erreur_serveur($e);
}
