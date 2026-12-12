<?php
declare(strict_types=1);








require __DIR__ . '/lib/espace.php';
require __DIR__ . '/lib/sauvegarde.php';
require __DIR__ . '/lib/google.php';


function reglages_pour_malik(): array
{
    $auj = jour_paris();
    return [
        'prix' => prix_site(), 'aujourdhui' => $auj, 'garanti_jusqu' => garanti_jusqu($auj),
        'limites' => ['bas' => PRIX_DOUTE_BAS, 'haut' => PRIX_DOUTE_HAUT, 'min' => PRIX_MIN, 'max' => PRIX_MAX],
        'annonces' => annonces_actives(),
        'abonnes' => nombre_abonnes(), 'alertes_en_attente' => alertes_en_attente(),
        'visites' => visites_resume(),
        'avis' => avis_pour_malik(),
        'sauvegarde' => reglage_site('sauvegarde'), 'sauvegarde_zip' => zip_chiffre_possible(),

        'connexions' => array_values((array) (reglage_site('connexions') ?? [])), 'messages_a_repondre' => messages_a_repondre(),
        'google' => ['pret' => google_cle() !== null, 'client_id' => (string) ((reglage_site('google') ?? [])['client_id'] ?? ''), 'retour' => google_retour()],


        'place' => place_pour_malik(),

        'boxtal' => boxtal_pour_malik(),
    ];
}



function lire_deux_prix(array $b): array
{
    $depot = lire_prix($b['depot'] ?? null);
    if ($depot === null) refus('prix');
    $k = $b['kg'] ?? null;
    $kg = $k === null || $k === '' ? lire_prix($depot - ECART_DEPOT) : lire_prix($k);
    if ($kg === null) refus('prix');
    return [$kg, $depot];
}




function prix_douteux(float $kg, float $depot, array $p0): bool
{
    $loin = fn (float $n, float $avant) => abs($n - $avant) / max($avant, 1) > 0.25;
    return $kg < PRIX_DOUTE_BAS || $kg > PRIX_DOUTE_HAUT || $loin($kg, (float) $p0['kg'])
        || $depot < PRIX_DOUTE_BAS + ECART_DEPOT || $depot > PRIX_DOUTE_HAUT + ECART_DEPOT || $loin($depot, (float) $p0['depot']);
}





const GESTION_ESSAIS_PAR_APPAREIL = 20, GESTION_ECHECS_ALERTE = CODE_ESSAIS;




function alerte_echecs_gestion(int $echecs, bool $admin): void
{
    if (!$admin || $echecs < GESTION_ECHECS_ALERTE) return;
    apres_reponse(fn () => alerter_malik('echecs-gestion', 'Gestion : connexion par code fermée jusqu\'à demain',
        GESTION_ECHECS_ALERTE . ' codes faux aujourd\'hui pour ton adresse : la connexion par code à ta page de gestion est fermée jusqu\'à demain. Si ce n\'est pas toi, quelqu\'un essaie peut-être d\'entrer : ne donne ton code à personne. Google te laisse toujours entrer.'));
}


function exiger_admin(): string
{
    $s = lire_cookie_signe(COOKIE_GESTION, 'gestion');
    $email = is_string($s['e'] ?? null) ? $s['e'] : '';

    $emis = (int) ($s['exp'] ?? 0) - GESTION_JOURS * 86400000;
    if ($email === '' || !in_array($email, admins(), true) || $emis < (int) (reglage_site('gestion_epoch') ?? 0)) refus('connexion', 401);
    return $email;
}

$chemin = trim((string) ($_GET['chemin'] ?? ''), '/');
$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    menage_du_jour();
    switch ("$methode $chemin") {




        case 'POST code':
            origine_refusee();
            $b = corps_json();
            if (!$b) refus('illisible');
            if (robot($b)) repondre(['ok' => true]);
            $email = email_valide($b['email'] ?? null);
            if (!$email) refus('email');
            if (!sous_la_limite('codeg:' . empreinte_ip(), 12)) refus('trop_jour', 429);
            $r = envoyer_code_gestion($email, in_array($email, admins(), true));
            if ($r !== 'ok') refus($r, 429);
            repondre(['ok' => true]);







        case 'POST connexion':
            origine_refusee();
            $b = corps_json();
            $email = email_valide($b['email'] ?? null);
            if (!$b || !$email) refus('email');
            $code = (string) preg_replace('/\s/', '', (string) ($b['code'] ?? ''));
            if (preg_match('/^\d{6}$/', $code)) refus('recharger');
            if (!sous_la_limite('cxg:' . empreinte_ip(), GESTION_ESSAIS_PAR_APPAREIL)) refus('trop_jour', 429);
            $admin = in_array($email, admins(), true);
            [$r, $echecs] = verifier_code_gestion($email, $code, $admin);
            alerte_echecs_gestion($echecs, $admin);
            if ($r !== 'ok') refus($r, $r === 'code_faux' ? 400 : 429);
            noter_connexion_gestion($email);
            repondre(['email' => $email], 200, cookie_gestion($email));

        case 'DELETE connexion':
            origine_refusee();
            repondre(['ok' => true], 200, cookie_efface(COOKIE_GESTION, 'Strict'));


        case 'GET demandes':
            $email = exiger_admin();
            $etat = ($_GET['etat'] ?? '') === 'toutes' ? 'toutes' : 'a_traiter';
            repondre(['email' => $email, 'envois' => demandes_pour_malik($etat)]);


        case 'POST demandes':
            origine_refusee();
            exiger_admin();
            $b = corps_json();
            $action = (string) ($b['action'] ?? '');

            if (!in_array($action, ['traite', 'remettre', 'recu', 'sans_recu', 'pese', 'sans_pese', 'accord', 'sans_accord', 'paye', 'sans_paye', 'retard'], true)) refus('action');
            $e = marquer_envoi((string) ($b['envoi'] ?? ''), $action, 'Malik (site)', '', is_array($b['valeurs'] ?? null) ? $b['valeurs'] : [], false, $issue);


            if ($issue === 'change') refus('change', 409);
            if (!$e) refus($action === 'pese' ? 'poids' : 'introuvable', $action === 'pese' ? 400 : 404);
            repondre(['envoi' => $e, 'whatsapp' => $issue === 'fait' ? prevenir_etape($e, $action) : null]);


        case 'GET comptes':
            exiger_admin();
            repondre(['comptes' => comptes_pour_malik()]);



        case 'POST comptes':
            origine_refusee();
            exiger_admin();
            $b = corps_json() ?? [];
            $action = (string) ($b['action'] ?? '');
            if (!in_array($action, ['test', 'sans_test'], true)) refus('action');
            if (!marquer_test((string) ($b['compte'] ?? ''), $action === 'test')) refus('introuvable', 404);
            repondre(['comptes' => comptes_pour_malik()]);



        case 'GET reglages':
            exiger_admin();
            repondre(reglages_pour_malik());



        case 'POST prix':
            origine_refusee();
            $email = exiger_admin();
            $b = corps_json() ?? [];

            [$kg, $depot] = lire_deux_prix($b);
            $p0 = prix_site();
            $avant = $p0['kg'];
            if (abs($kg - $avant) < 0.001 && abs($depot - $p0['depot']) < 0.001) refus('meme_prix');
            if (prix_douteux($kg, $depot, $p0) && ($b['confirme'] ?? null) !== true) refus('confirmer', 409);
            [$ancien] = changer_prix($kg, $email, $depot);
            $prevenus = 0;
            if ($kg > $ancien['kg'] && ($b['prevenir'] ?? true) !== false) $prevenus = programmer_alertes($kg);
            elseif ($kg < $ancien['kg']) annuler_alertes();
            repondre(reglages_pour_malik() + ['prevenus' => $prevenus]);



        case 'POST prix-programme':
            origine_refusee();
            $email = exiger_admin();
            $b = corps_json() ?? [];
            if (($b['action'] ?? '') === 'annuler') {


                if (!prix_site()['programme']) refus('plus_programme', 409);
                programmer_prix(null, $email);
                repondre(reglages_pour_malik());
            }
            [$kg, $depot] = lire_deux_prix($b);
            $jour = jour_valide($b['jour'] ?? null);
            if (!$jour || $jour <= jour_paris() || $jour > plus_jours(jour_paris(), 366)) refus('jour');

            if (prix_douteux($kg, $depot, prix_site()) && ($b['confirme'] ?? null) !== true) refus('confirmer', 409);
            programmer_prix(['kg' => $kg, 'depot' => $depot, 'jour' => $jour, 'prevenir' => ($b['prevenir'] ?? true) !== false], $email);
            repondre(reglages_pour_malik());


        case 'POST annonces':
            origine_refusee();
            $email = exiger_admin();
            $b = corps_json() ?? [];
            if (($b['action'] ?? '') === 'retirer') {
                if (!retirer_annonce((string) ($b['id'] ?? ''), $email)) refus('introuvable', 404);
            } else {
                $a = lire_annonce($b);
                if (is_string($a)) refus($a);
                ajouter_annonce($a, $email);
            }
            repondre(reglages_pour_malik());


        case 'POST google':
            origine_refusee();
            $email = exiger_admin();
            $b = corps_json() ?? [];
            $id = trim((string) ($b['client_id'] ?? ''));
            $secret = trim((string) ($b['secret'] ?? ''));
            if ($id === '' && $secret === '') { ecrire_reglage_site('google', null, $email); repondre(['google' => ['pret' => false]]); }
            if (!preg_match('/^[0-9]{6,}-[a-z0-9]{10,}\.apps\.googleusercontent\.com$/', $id)) refus('client_id');
            if (!preg_match('/^[A-Za-z0-9_-]{20,80}$/', $secret)) refus('secret');
            ecrire_reglage_site('google', ['client_id' => $id, 'secret' => chiffrer($secret)], $email);
            repondre(['google' => ['pret' => true, 'client_id' => $id, 'retour' => google_retour()]]);






        case 'POST boxtal':
            origine_refusee();
            $email = exiger_admin();
            $b = corps_json() ?? [];
            $action = (string) ($b['action'] ?? '');
            $err = '';
            $et = null;
            switch ($action) {
                case 'brancher':
                    $err = boxtal_brancher($b, $email);
                    break;
                case 'debrancher':
                    boxtal_debrancher($email);
                    break;
                case 'contenu':
                    $r = reglage_site('boxtal');
                    if (!is_array($r) || !in_array($b['contenu'] ?? null, array_column((array) ($r['contenus'] ?? []), 'id'), true)) refus('boxtal_contenu');
                    ecrire_reglage_site('boxtal', ['contenu' => (string) $b['contenu']] + $r, $email);
                    break;
                case 'commander':
                    $e = lire_envoi((string) ($b['envoi'] ?? ''));
                    if (!$e) refus('introuvable', 404);
                    [$et, $err] = boxtal_commander($e, $b, $email);
                    break;

                case 'prix':
                    $e = lire_envoi((string) ($b['envoi'] ?? ''));
                    if (!$e) refus('introuvable', 404);
                    [$offres, $err] = boxtal_devis($e, $b);
                    if ($err === '') repondre(['offres' => $offres]);
                    break;

                case 'points':
                    $liste = boxtal_points_chercher();
                    if ($liste === null) refus('boxtal_points', 502);
                    repondre(['points' => (object) $liste, 'reseaux' => BOXTAL_RESEAUX]);
                case 'point': case 'sans_point':
                    if (!boxtal_point_choisir((string) ($b['operateur'] ?? ''), $action === 'point' && is_array($b['point'] ?? null) ? $b['point'] : null, $email)) refus('boxtal_point');
                    break;
                case 'relire': case 'renvoyer': case 'annuler':
                    $et = lire_etiquette((string) ($b['etiquette'] ?? ''));
                    if (!$et) refus('introuvable', 404);
                    $err = $action === 'relire' ? ($et['mode'] === 'main' ? 'boxtal_rien' : boxtal_relire($et)) : ($action === 'renvoyer'
                        ? ($et['recu_le'] && !$et['envoye_le'] ? boxtal_envoyer_au_client($et) : 'boxtal_rien')
                        : ($et['mode'] === 'main' ? etiquette_retirer($et, $email) : boxtal_annuler($et, $email)));

                    if ($err === 'boxtal_pas_encore') { repondre(['boxtal' => boxtal_pour_malik(), 'pas_encore' => true]); }
                    break;
                default:
                    refus('action');
            }
            if ($err !== '') {

                if (str_starts_with($err, 'boxtal_commande:')) repondre(['erreur' => 'boxtal_commande', 'detail' => substr($err, 16)], 422);
                refus($err, in_array($err, ['boxtal_refus'], true) ? 403 : 400);
            }
            repondre(['boxtal' => boxtal_pour_malik(), 'etiquette' => $et ? etiquette_pour_malik($et) : null]);



        case 'POST etiquette':
            origine_refusee();
            $email = exiger_admin();
            if (!$_POST && !$_FILES) refus((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 ? 'etiquette_pdf' : 'illisible');
            $e = lire_envoi((string) ($_POST['envoi'] ?? ''));
            if (!$e) refus('introuvable', 404);
            $fichiers = [];
            for ($i = 1; $i <= 6; $i++) {
                $f = $_FILES['pdf' . $i] ?? null;
                if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || (int) $f['size'] > BOXTAL_PDF_MAX) refus('etiquette_pdf');
                $fichiers[] = (string) file_get_contents($f['tmp_name']);
            }
            [$et, $err] = etiquette_deposer($e, $fichiers, (string) ($_POST['transporteur'] ?? ''), $email);
            if (!$et) refus($err);

            repondre(['etiquette' => etiquette_pour_malik($et), 'mail' => $err === '']);


        case 'GET etiquette':
            exiger_admin();
            $et = lire_etiquette((string) ($_GET['id'] ?? ''));
            $pdfs = $et ? pdfs_etiquette($et) : [];
            $n = max(1, (int) ($_GET['n'] ?? 1));
            $e = $et ? lire_envoi($et['envoi']) : null;
            if (!isset($pdfs[$n - 1]) || !$e) refus('absente', 404);
            servir_pdf($pdfs[$n - 1], 'etiquette-' . $e['reference'] . (count($pdfs) > 1 ? '-' . $n : '') . '.pdf');




        case 'POST sauvegarde':
            origine_refusee();
            $email = exiger_admin();
            $b = corps_json() ?? [];
            $mdp = (string) ($b['mot_de_passe'] ?? '');
            if (mb_strlen($mdp) < 16 || mb_strlen($mdp) > 200) refus('mot_de_passe');
            servir_sauvegarde($mdp, $email);


        case 'GET piece':
            exiger_admin();
            $c = lire_compte((string) ($_GET['compte'] ?? ''));
            $face = (string) ($_GET['face'] ?? '');
            $octets = $c && in_array($face, ['recto', 'verso'], true) ? lire_photo($c['id'], $c['piece'][$face] ?? null) : null;
            if ($octets === null) refus('absente', 404);
            servir_photo($octets);


        case 'GET messages':
            exiger_admin();
            repondre(['messages' => messages_pour_malik()]);

        case 'POST messages':
            origine_refusee();
            exiger_admin();
            $b = corps_json() ?? [];
            $action = (string) ($b['action'] ?? '');
            if (!in_array($action, ['repondu', 'a_repondre', 'supprimer'], true)) refus('action');
            if (!marquer_message((string) ($b['id'] ?? ''), $action)) refus('introuvable', 404);
            repondre(['messages' => messages_pour_malik()]);

        case 'GET message-photo':
            exiger_admin();
            $octets = photo_message((string) ($_GET['id'] ?? ''), (int) ($_GET['n'] ?? 0));
            if ($octets === null) refus('absente', 404);
            servir_image($octets);



        case 'POST assistant':
            origine_refusee();
            $email = exiger_admin();
            $b = corps_json() ?? [];

            $actif = $b['actif'] ?? null;
            $invitation = $b['invitation'] ?? null;
            if (($actif !== null && !is_bool($actif)) || ($invitation !== null && !is_bool($invitation)) || ($actif === null && $invitation === null)) refus('illisible');
            ecrire_reglage_site('assistant', ['actif' => $actif ?? assistant_actif(), 'invitation' => $invitation ?? assistant_invitation(), 'le' => iso()], $email);
            repondre(assistant_resume(plus_jours(jour_paris(), -29)));


        case 'POST assistant/questions':
            origine_refusee();
            exiger_admin();
            $b = corps_json() ?? [];
            if (($b['tout'] ?? null) === true) bd()->exec('DELETE FROM site_assistant_questions');
            elseif (is_string($b['id'] ?? null) && $b['id'] !== '') bd()->prepare('DELETE FROM site_assistant_questions WHERE id = ?')->execute([$b['id']]);
            else refus('illisible');
            repondre(assistant_resume(plus_jours(jour_paris(), -29)));

        case 'GET visites':
            exiger_admin();
            repondre(visites_detail());




        case 'POST avis':
            origine_refusee();
            exiger_admin();
            $b = corps_json() ?? [];
            $action = (string) ($b['action'] ?? '');
            if (isset($b['lien'])) {
                if (!in_array($action, ['afficher', 'retirer', 'supprimer'], true)) refus('action');
                if (!gerer_avis_lien((string) $b['lien'], $action)) refus('introuvable', 404);
                repondre(['avis' => avis_pour_malik()]);
            }
            if (!in_array($action, ['afficher', 'retirer'], true)) refus('action');
            if (!afficher_avis((string) ($b['envoi'] ?? ''), $action === 'afficher')) refus('introuvable', 404);
            repondre(['avis' => avis_pour_malik()]);



        case 'GET notifications':
            exiger_admin();
            repondre(notifs_pour_malik());



        case 'POST notifications':
            origine_refusee();
            $email = exiger_admin();
            $b = corps_json() ?? [];
            $action = (string) ($b['action'] ?? '');
            if ($action === 'activer') {
                $abo = $b['abonnement'] ?? null;
                $err = notif_abonner($abo, $email);
                if ($err !== null) refus($err);
                repondre(notifs_pour_malik(trim((string) $abo['endpoint'])));
            }
            $endpoint = (string) ($b['endpoint'] ?? '');
            if ($action === 'couper') {
                $l = notif_ligne($endpoint);
                if ($l) notif_effacer((string) $l['id']);
                repondre(notifs_pour_malik());
            }
            if ($action === 'essai') {
                if (!sous_la_limite('notif-essai', NOTIF_ESSAIS_PAR_JOUR)) refus('trop', 429);
                $r = notif_essai($endpoint);
                if ($r === 'perdu') refus('perdu', 404);
                if ($r === 'push') refus('push', 502);
                repondre(notifs_pour_malik($endpoint));
            }
            refus('action');



        case 'POST notifications/detail':
            origine_refusee();
            exiger_admin();
            $b = corps_json() ?? [];
            repondre(['notifications' => notif_detail((string) ($b['endpoint'] ?? ''))]);


        case 'POST deconnecter-tout':
            origine_refusee();
            $email = exiger_admin();
            ecrire_reglage_site('gestion_epoch', ms(), $email);

            $b = corps_json() ?? [];
            notif_garder_seulement(is_string($b['endpoint'] ?? null) ? $b['endpoint'] : '');
            usleep(3000);
            repondre(['ok' => true], 200, cookie_gestion($email));

        default:
            refus('inconnu', 404);
    }
} catch (Throwable $e) {
    erreur_serveur($e);
}
