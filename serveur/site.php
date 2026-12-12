<?php
declare(strict_types=1);












require __DIR__ . '/lib/espace.php';

$chemin = trim((string) ($_GET['chemin'] ?? ''), '/');
$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    menage_du_jour();
    switch ("$methode $chemin") {
        case 'GET infos':
            if (!est_robot()) {
                $page = page_visitee($_GET['p'] ?? null);
                $source = source_visite($_GET['r'] ?? null, $_GET['q'] ?? null);
                if ($page !== null) apres_reponse(fn () => compter_visite($page, $source));

                $v = (string) ($_GET['v'] ?? '');
                if ($v === 'n' || $v === 'r') apres_reponse(fn () => compter_visite('(visiteurs)', $v === 'n' ? 'nouveau' : 'revenu'));
            }
            envoyer_alertes_en_attente();
            repondre(infos_publiques());



        case 'GET avis':
            repondre(avis_publics());





        case 'POST avis-lien/lire':
            origine_refusee();
            if (!sous_la_limite('avl:' . empreinte_ip(), 120)) refus('trop', 429);
            $b = corps_json() ?? [];
            $l = lien_avis_par_jeton((string) ($b['j'] ?? ''));
            if (!$l) refus('lien', 404);
            if (!$l['avis'] && !lien_avis_ouvert($l)) refus('expire', 410);
            repondre(['initiales' => $l['initiales'], 'prenom' => $l['prenom'], 'donne' => (bool) $l['avis'], 'compte' => (bool) $l['compte']]);

        case 'POST avis-lien':
            origine_refusee();
            if (!sous_la_limite('avl:' . empreinte_ip(), 120)) refus('trop', 429);
            $b = corps_json();
            if (!$b) refus('illisible');
            $l = lien_avis_par_jeton((string) ($b['j'] ?? ''));
            if (!$l) refus('lien', 404);
            if ($l['avis']) refus('deja', 409);
            if (!lien_avis_ouvert($l)) refus('expire', 410);
            if (($b['public'] ?? false) !== true) refus('accord');
            $a = lire_avis($b);
            if (!$a) refus('note');
            $n = noter_avis_lien($l, $a);
            if (!$n) refus('lien', 404);
            $c = $n['compte'] ? lire_compte($n['compte']) : null;
            if (!$c || !est_test($c)) apres_reponse(fn () => mail_avis_lien($n, $c));
            repondre(['ok' => true, 'compte' => (bool) $n['compte']]);


        case 'POST contact':
            origine_refusee();
            recevoir_contact();



        case 'POST assistant':
            origine_refusee();
            $b = corps_json() ?? [];
            if (!est_robot()) compter_assistant((string) ($b['e'] ?? ''));
            repondre(['ok' => true]);


        case 'POST assistant/question':
            origine_refusee();
            $b = corps_json() ?? [];
            if (!est_robot()) garder_question_assistant($b);
            repondre(['ok' => true]);

        case 'POST alerte':
            origine_refusee();
            $b = corps_json();
            if (!$b) refus('illisible');
            if (robot($b)) repondre(['ok' => true]);
            $email = email_valide($b['email'] ?? null);
            if (!$email) refus('email');
            if (inscrire_alerte($email, langue_de($b['langue'] ?? null)) === 'trop') refus('trop', 429);
            repondre(['ok' => true]);

        case 'POST alerte/confirmer':
            origine_refusee();
            $b = corps_json() ?? [];
            if (!confirmer_alerte((string) ($b['j'] ?? ''))) refus('lien', 404);
            repondre(['ok' => true]);

        case 'POST alerte/desinscrire':
            origine_refusee();
            $b = corps_json() ?? [];
            $j = (string) ($b['j'] ?? ($_GET['j'] ?? ''));

            if (!desinscrire_alerte($j) && !preg_match('/^[0-9a-f]{32}$/', $j)) refus('lien', 404);
            repondre(['ok' => true]);

        case 'GET entreprises':
            $q = texte($_GET['q'] ?? null, 100);
            if (mb_strlen($q) < 3) repondre(['entreprises' => []]);
            if (!sous_la_limite('an:' . empreinte_ip(), 400) || !sous_la_limite('annuaire-jour', 6000)) refus('trop', 429);
            repondre(['entreprises' => chercher_entreprises($q)]);

        default:
            refus('inconnu', 404);
    }
} catch (Throwable $e) {
    erreur_serveur($e);
}
