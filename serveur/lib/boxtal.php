<?php
declare(strict_types=1);















require_once __DIR__ . '/espace.php';



const BOXTAL_OFFRES = [
    'POFR-ColissimoExpert' => 'Colissimo, avec signature',
    'POFR-ColissimoAccess' => 'Colissimo, sans signature',
];
const BOXTAL_OFFRE_DEFAUT = 'POFR-ColissimoExpert';
const BOXTAL_COMMANDES_PAR_JOUR = 10;
const BOXTAL_DIMENSIONS_DEFAUT = [30, 20, 15];
const BOXTAL_PDF_MAX = 5 * 1024 * 1024;
const BOXTAL_CONTENU_TEXTE = 'Outils usagés en carbure de tungstène (ferraille)';


function boxtal_reglage(): ?array
{
    $r = reglage_site('boxtal');
    return is_array($r) && !empty($r['cle']) && !empty($r['secret']) ? $r : null;
}


function boxtal_base(string $mode): string
{
    $essai = mode_essai() ? (string) reglage('boxtal_url', '') : '';
    if ($essai !== '') return rtrim($essai, '/');
    return $mode === 'prod' ? 'https://api.boxtal.com' : 'https://api.boxtal.build';
}



function boxtal_base_v1(string $mode): string
{
    $essai = mode_essai() ? (string) reglage('boxtal_v1_url', '') : '';
    if ($essai !== '') return rtrim($essai, '/');
    return $mode === 'prod' ? 'https://www.envoimoinscher.com/api/v1' : 'https://test.envoimoinscher.com/api/v1';
}


const BOXTAL_RESEAUX = ['MONR' => 'Mondial Relay', 'CHRP' => 'Chronopost (relais Pickup)', 'UPSE' => 'UPS (Access Point)'];


const BOXTAL_TAILLES = ['petit' => [25, 15, 10], 'moyen' => [35, 25, 15], 'grand' => [50, 35, 30]];


function boxtal_callback(): string
{
    return adresse_site() . '/api/boxtal/evenement';
}


function boxtal_appel(array $r, string $methode, string $chemin, ?array $corps = null): array
{
    $secret = dechiffrer((string) $r['secret']);
    if ($secret === null) throw new RuntimeException('clé Boxtal illisible');
    $ch = curl_init(boxtal_base((string) $r['mode']) . $chemin);
    $entetes = ['Authorization: Basic ' . base64_encode($r['cle'] . ':' . $secret), 'Accept: application/json'];
    $options = [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 25];
    if ($corps !== null) {
        $entetes[] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $options[CURLOPT_HTTPHEADER] = $entetes;
    curl_setopt_array($ch, $options);
    $brut = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($brut === false || $code === 0) throw new RuntimeException('boxtal_injoignable ' . curl_error($ch));
    $json = json_decode((string) $brut, true);
    return [$code, is_array($json) ? $json : null];
}


function boxtal_erreur(?array $json, int $code): string
{
    $morceaux = [];
    foreach ((array) ($json['errors'] ?? []) as $err) {
        if (!is_array($err)) continue;
        $champs = [];
        foreach ((array) ($err['parameters'] ?? []) as $p) {
            if (is_array($p)) $champs[] = trim(($p['code'] ?? '') . ' ' . (isset($p['field']) ? '(' . $p['field'] . ')' : ''));
        }
        $morceaux[] = trim((string) ($err['code'] ?? '') . ($champs ? ' : ' . implode(', ', $champs) : ''));
    }
    return coupe($morceaux ? implode(' ; ', $morceaux) : 'réponse ' . $code, 300);
}


function boxtal_pour_malik(): array
{
    $r = reglage_site('boxtal');
    $r = is_array($r) ? $r : [];
    $pret = boxtal_reglage() !== null;
    return [
        'pret' => $pret && !empty($r['contenu']) && !empty($r['dest']), 'branche' => $pret,
        'mode' => ($r['mode'] ?? 'test') === 'prod' ? 'prod' : 'test',
        'cle' => $pret ? '…' . substr((string) $r['cle'], -4) : '',
        'dest' => $r['dest'] ?? null, 'contenus' => $r['contenus'] ?? [], 'contenu' => $r['contenu'] ?? '',
        'webhook' => !empty($r['webhook']['id']), 'offres' => BOXTAL_OFFRES,
        'offre' => isset(BOXTAL_OFFRES[$r['offre'] ?? '']) ? $r['offre'] : BOXTAL_OFFRE_DEFAUT,
        'dimensions' => $r['dimensions'] ?? BOXTAL_DIMENSIONS_DEFAUT, 'assure' => $r['assure'] ?? true,
        'le' => $r['le'] ?? null, 'callback' => boxtal_callback(), 'aujourdhui' => boxtal_commandes_du_jour(),
        'par_jour' => BOXTAL_COMMANDES_PAR_JOUR,


        'prix' => $pret && !empty($r['v1']['cle']) && !empty($r['v1']['secret']), 'cle_prix' => !empty($r['v1']['cle']) ? '…' . substr((string) $r['v1']['cle'], -4) : '',
        'points' => (object) ($r['points'] ?? []), 'reseaux' => BOXTAL_RESEAUX, 'tailles' => BOXTAL_TAILLES,
        'ecart' => round((float) prix_site()['depot'] - (float) prix_site()['kg'], 2),
    ];
}


function boxtal_lire_dest(array $b): ?array
{
    $d = [
        'prenom' => texte($b['prenom'] ?? null, 60), 'nom' => texte($b['nom'] ?? null, 60),
        'telephone' => numero_international((string) ($b['telephone'] ?? '')), 'email' => email_valide($b['email'] ?? null),
        'adresse' => texte($b['adresse'] ?? null, 120), 'cp' => texte($b['cp'] ?? null, 5), 'ville' => texte($b['ville'] ?? null, 60),
    ];
    if ($d['prenom'] === '' || $d['nom'] === '' || !$d['telephone'] || !$d['email'] || $d['adresse'] === '' || $d['ville'] === ''
        || !preg_match('/^\d{5}$/', $d['cp'])) return null;
    return $d;
}



function boxtal_brancher(array $b, string $par): string
{
    $avant = reglage_site('boxtal');
    $avant = is_array($avant) ? $avant : [];
    $mode = ($b['mode'] ?? '') === 'prod' ? 'prod' : 'test';
    $cle = trim((string) ($b['cle'] ?? ''));
    $secret = trim((string) ($b['secret'] ?? ''));

    if ($secret === '' && !empty($avant['secret']) && ($avant['mode'] ?? 'test') === $mode && ($cle === '' || $cle === ($avant['cle'] ?? ''))) {
        $cle = (string) $avant['cle'];
        $secret = (string) dechiffrer((string) $avant['secret']);
    }
    if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $cle)) return 'boxtal_cle';
    if (!preg_match('/^[A-Za-z0-9_-]{8,120}$/', $secret)) return 'boxtal_secret';
    $dest = boxtal_lire_dest(is_array($b['dest'] ?? null) ? $b['dest'] : []);
    if (!$dest) return 'boxtal_dest';
    $r = ['mode' => $mode, 'cle' => $cle, 'secret' => chiffrer($secret)];

    [$code, $json] = boxtal_appel($r, 'GET', '/shipping/v3.1/content-category?language=fr');
    if ($code === 401 || $code === 403) return 'boxtal_refus';
    if ($code !== 200 || !is_array($json['content'] ?? null)) return 'boxtal_reponse';
    $contenus = [];
    foreach ($json['content'] as $x) {
        if (is_array($x) && is_string($x['id'] ?? null) && is_string($x['label'] ?? null)) $contenus[] = ['id' => coupe($x['id'], 60), 'label' => coupe($x['label'], 80)];
        if (count($contenus) >= 400) break;
    }
    $contenu = (string) ($b['contenu'] ?? ($avant['contenu'] ?? ''));
    if (!in_array($contenu, array_column($contenus, 'id'), true)) $contenu = boxtal_contenu_probable($contenus);

    $cleP = trim((string) ($b['cle_prix'] ?? ''));
    $secretP = trim((string) ($b['secret_prix'] ?? ''));
    $v1 = null;
    if ($cleP === '' && $secretP === '' && !empty($avant['v1']) && ($avant['mode'] ?? 'test') === $mode) {
        $v1 = $avant['v1'];
    } elseif ($cleP !== '' || $secretP !== '') {
        if ($secretP === '' && !empty($avant['v1']['secret']) && $cleP === ($avant['v1']['cle'] ?? '') && ($avant['mode'] ?? 'test') === $mode) $secretP = (string) dechiffrer((string) $avant['v1']['secret']);
        if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $cleP) || !preg_match('/^[A-Za-z0-9_-]{8,120}$/', $secretP)) return 'boxtal_cle_prix';
        $v1 = ['cle' => $cleP, 'secret' => chiffrer($secretP)];
        [$code] = boxtal_appel_v1(['mode' => $mode, 'v1' => $v1], '/contents', []);
        if ($code === 401 || $code === 403) return 'boxtal_refus_prix';
        if ($code !== 200) return 'boxtal_reponse';
    }

    $hook = boxtal_abonner($r);
    if ($hook === null) return 'boxtal_webhook';
    if ($v1) $r['v1'] = $v1;
    if (($avant['mode'] ?? 'test') === $mode && !empty($avant['points'])) $r['points'] = $avant['points'];
    $r += ['webhook' => $hook, 'dest' => $dest, 'contenus' => $contenus, 'contenu' => $contenu,
        'offre' => isset(BOXTAL_OFFRES[$b['offre'] ?? '']) ? $b['offre'] : ($avant['offre'] ?? BOXTAL_OFFRE_DEFAUT),
        'dimensions' => boxtal_lire_dimensions($b['dimensions'] ?? null) ?? ($avant['dimensions'] ?? BOXTAL_DIMENSIONS_DEFAUT),
        'assure' => array_key_exists('assure', $b) ? (bool) $b['assure'] : ($avant['assure'] ?? true), 'le' => iso()];
    ecrire_reglage_site('boxtal', $r, $par);
    return '';
}


function boxtal_contenu_probable(array $contenus): string
{
    foreach (['/outil/i', '/quincaill/i', '/m[ée]ta/i', '/ferraille|d[ée]chet|r[ée]cup/i', '/pi[èe]ce/i'] as $motif) {
        foreach ($contenus as $x) if (preg_match($motif, $x['label'])) return $x['id'];
    }
    return '';
}


function boxtal_abonner(array $r): ?array
{
    $url = boxtal_callback();
    [$code, $json] = boxtal_appel($r, 'GET', '/shipping/v3.1/subscription');
    if ($code === 200) {
        foreach ((array) ($json['content'] ?? []) as $s) {
            if (is_array($s) && ($s['callbackUrl'] ?? '') === $url && is_scalar($s['id'] ?? null)) {
                boxtal_appel($r, 'DELETE', '/shipping/v3.1/subscription/' . rawurlencode((string) $s['id']));
            }
        }
    }
    $cle = bin2hex(random_bytes(24));
    [$code, $json] = boxtal_appel($r, 'POST', '/shipping/v3.1/subscription', ['eventType' => 'DOCUMENT_CREATED', 'callbackUrl' => $url, 'webhookSecret' => $cle]);
    $id = $json['content']['id'] ?? ($json['id'] ?? null);
    if ($code < 200 || $code >= 300 || !is_scalar($id)) {
        journaliser('Boxtal : abonnement au webhook refusé (' . $code . ' ' . boxtal_erreur($json, $code) . ')');
        return null;
    }
    return ['id' => (string) $id, 'secret' => chiffrer($cle), 'url' => $url];
}






function boxtal_appel_v1(array $r, string $chemin, array $params): array
{
    $secret = dechiffrer((string) ($r['v1']['secret'] ?? ''));
    if ($secret === null || empty($r['v1']['cle'])) throw new RuntimeException('clé Boxtal (prix) illisible');
    $q = implode('&', array_map(fn ($k, $v) => str_replace('%2E', '.', rawurlencode((string) $k)) . '=' . rawurlencode((string) $v), array_keys($params), $params));
    $ch = curl_init(boxtal_base_v1((string) $r['mode']) . $chemin . ($q !== '' ? '?' . $q : ''));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 25,
        CURLOPT_HTTPHEADER => ['Authorization: Basic ' . base64_encode($r['v1']['cle'] . ':' . $secret), 'Accept: application/xml']]);
    $brut = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($brut === false || $code === 0) throw new RuntimeException('boxtal_injoignable ' . curl_error($ch));
    $avant = libxml_use_internal_errors(true);
    $xml = simplexml_load_string((string) $brut, 'SimpleXMLElement', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($avant);
    return [$code, $xml === false ? null : $xml];
}


function boxtal_nombre($x): ?float
{
    $s = trim((string) $x);
    return is_numeric($s) ? round((float) $s, 2) : null;
}





function boxtal_devis(array $e, array $b): array
{
    $r = boxtal_reglage();
    if (!$r || empty($r['v1']['cle']) || empty($r['dest']) || empty($r['contenu'])) return [null, 'boxtal_pas_pret'];
    $c = lire_compte($e['compte']);
    if (!$c) return [null, 'introuvable'];
    if (!preg_match('/^\d{5}$/', (string) $c['cp']) || $c['ville'] === '') return [null, 'boxtal_adresse'];
    $colis = boxtal_lire_colis($b['colis'] ?? null, $e);
    if (!$colis) return [null, 'boxtal_colis'];
    if (!preg_match('/(\d{5})$/', (string) $r['contenu'], $m)) return [null, 'boxtal_contenu'];
    $d = $r['dest'];
    $pro = ($c['profil'] ?? '') === 'professionnel' && trim((string) $c['entreprise']) !== '';
    $p = ['code_contenu' => $m[1], 'expediteur.pays' => 'FR', 'expediteur.code_postal' => $c['cp'], 'expediteur.ville' => $c['ville'],
        'expediteur.type' => $pro ? 'entreprise' : 'particulier', 'destinataire.pays' => 'FR', 'destinataire.code_postal' => $d['cp'],
        'destinataire.ville' => $d['ville'], 'destinataire.type' => 'entreprise'];
    $valeur = 0.0;
    foreach ($colis as $i => $x) {
        $n = $i + 1;
        $p["colis_$n.poids"] = $x['poids'];
        [$p["colis_$n.longueur"], $p["colis_$n.largeur"], $p["colis_$n.hauteur"]] = $x['dimensions'];
        $valeur += ((float) ($e['colis'][$i]['poids'] ?? 0)) * (float) ($e['prix_kg'] ?? 0);
    }
    $assure = (bool) ($b['assure'] ?? true);
    if ($assure && $valeur > 0) { $p['assurance'] = 'true'; $p['colis.valeur'] = round($valeur, 2); }
    [$code, $xml] = boxtal_appel_v1($r, '/cotation', $p);
    if ($code === 401 || $code === 403) return [null, 'boxtal_refus_prix'];
    if ($code !== 200 || !$xml) {
        journaliser('Boxtal : prix refusés pour ' . $e['reference'] . ' (' . $code . ')');
        return [null, 'boxtal_reponse'];
    }
    $points = (array) ($r['points'] ?? []);
    $offres = [];
    foreach ($xml->xpath('//offer') ?: [] as $o) {
        $op = trim((string) $o->operator->code);
        $srv = trim((string) $o->service->code);
        $prix = boxtal_nombre($o->price->{'tax-exclusive'});
        if (!preg_match('/^[A-Z]{4}$/', $op) || !preg_match('/^[A-Za-z0-9]{2,60}$/', $srv) || $prix === null) continue;
        $depot = trim((string) $o->collection->type->code);
        if (in_array($depot, ['HOME', 'COMPANY'], true)) continue;
        $livraison = trim((string) $o->delivery->type->code);

        $ass = null;
        foreach (['./insurance/tax-exclusive', './/insurance/tax-exclusive', ".//option[code='assurance']//tax-exclusive"] as $chemin) {
            $t = $o->xpath($chemin);
            if ($t) { $ass = boxtal_nombre($t[0]); break; }
        }
        $nomOp = coupe(trim((string) $o->operator->label) ?: $op, 40);
        $nomSrv = trim((string) $o->service->label);
        $nom = $nomSrv === '' || stripos($nomSrv, $nomOp) !== false ? ($nomSrv ?: $nomOp) : $nomOp . ' · ' . $nomSrv;
        $relais = $livraison === 'PICKUP_POINT';
        $offres[] = [
            'code' => "$op-$srv", 'operateur' => $op, 'nom' => coupe($nom, 100), 'prix_ht' => $prix, 'assurance_ht' => $assure ? $ass : null,


            'sans_assurance' => $assure && $ass === null,
            'total_ht' => round($prix + ($assure && $ass !== null ? $ass : 0), 2),
            'depot' => $depot, 'depot_texte' => coupe(trim((string) $o->collection->label) ?: trim((string) $o->collection->type->label), 120),
            'livraison' => $livraison, 'livraison_texte' => coupe(trim((string) $o->delivery->label) ?: trim((string) $o->delivery->type->label), 120),
            'point_requis' => $relais, 'point' => $relais ? ($points[$op]['nom'] ?? null) : null,
            'utilisable' => !$relais || isset($points[$op]['code']),
            'raison' => $relais && !isset($points[$op]['code']) ? (isset(BOXTAL_RESEAUX[$op]) ? 'point' : 'reseau') : '',
        ];
    }
    usort($offres, fn ($a, $b) => [!$a['utilisable'], $a['total_ht']] <=> [!$b['utilisable'], $b['total_ht']]);
    return [array_slice($offres, 0, 12), ''];
}



function boxtal_points_chercher(): ?array
{
    $r = boxtal_reglage();
    if (!$r || empty($r['dest'])) return null;
    $d = $r['dest'];
    $q = 'countryIsoCode=FR&postalCode=' . rawurlencode($d['cp']) . '&city=' . rawurlencode($d['ville']) . '&street=' . rawurlencode($d['adresse'])
        . implode('', array_map(fn ($op) => '&searchNetworks=' . $op . '_NETWORK', array_keys(BOXTAL_RESEAUX)));
    [$code, $json] = boxtal_appel($r, 'GET', '/shipping/v3.2/parcel-point-by-network?' . $q);
    if ($code !== 200 || !is_array($json['content'] ?? null)) {
        journaliser('Boxtal : points relais pas lus (' . $code . ' ' . boxtal_erreur($json, $code) . ')');
        return null;
    }
    $par = [];
    foreach ($json['content'] as $x) {
        $pp = is_array($x['parcelPoint'] ?? null) ? $x['parcelPoint'] : null;
        if (!$pp || !is_scalar($pp['code'] ?? null)) continue;
        $l = is_array($pp['location'] ?? null) ? $pp['location'] : [];
        $reseaux = array_filter((array) ($pp['compatibleNetworks'] ?? []), 'is_string');
        if (!$reseaux && is_string($pp['network'] ?? null)) $reseaux = [$pp['network']];
        foreach ($reseaux as $reseau) {
            $op = substr($reseau, 0, 4);
            if (!isset(BOXTAL_RESEAUX[$op]) || count($par[$op] ?? []) >= 6) continue;
            $par[$op][] = ['code' => coupe((string) $pp['code'], 40), 'nom' => coupe(trim((string) ($pp['name'] ?? '')), 80),
                'adresse' => coupe(trim(trim((string) ($l['number'] ?? '') . ' ' . (string) ($l['street'] ?? '')) . ', ' . (string) ($l['postalCode'] ?? '') . ' ' . (string) ($l['city'] ?? '')), 140),
                'distance' => is_numeric($x['distanceFromSearchLocation'] ?? null) ? (int) $x['distanceFromSearchLocation'] : null];
        }
    }
    return $par;
}


function boxtal_point_choisir(string $op, ?array $point, string $par): bool
{
    $r = reglage_site('boxtal');
    if (!is_array($r) || !isset(BOXTAL_RESEAUX[$op])) return false;
    $points = (array) ($r['points'] ?? []);
    if ($point === null) unset($points[$op]);
    else {
        $code = trim((string) ($point['code'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $code)) return false;
        $points[$op] = ['code' => $code, 'nom' => texte($point['nom'] ?? null, 80), 'adresse' => texte($point['adresse'] ?? null, 140)];
    }
    $r['points'] = $points;
    ecrire_reglage_site('boxtal', $r, $par);
    return true;
}


function boxtal_debrancher(string $par): void
{
    $r = boxtal_reglage();
    if ($r && !empty($r['webhook']['id'])) {
        try {
            boxtal_appel($r, 'DELETE', '/shipping/v3.1/subscription/' . rawurlencode((string) $r['webhook']['id']));
        } catch (Throwable $e) {
            journaliser('Boxtal : abonnement pas retiré (' . resume_erreur($e) . ')');
        }
    }
    ecrire_reglage_site('boxtal', null, $par);
}


function boxtal_lire_dimensions($x): ?array
{
    if (!is_array($x) || count($x) !== 3) return null;
    $d = [];
    foreach (array_values($x) as $v) {
        if (!is_numeric($v) || (float) $v < 5 || (float) $v > 150) return null;
        $d[] = (int) round((float) $v);
    }
    rsort($d);
    return $d;
}

function boxtal_commandes_du_jour(): int
{
    $q = bd()->prepare('SELECT COUNT(*) FROM espace_etiquettes WHERE cree_le >= ?');
    $q->execute([substr(iso(ms() - 86400000), 0, 19)]);
    return (int) $q->fetchColumn();
}

function etiquette_depuis_ligne(array $l): array
{
    return [
        'id' => (string) $l['id'], 'envoi' => (string) $l['envoi'], 'commande' => (string) $l['commande'], 'mode' => (string) $l['mode'],
        'offre' => (string) $l['offre'], 'offre_nom' => (string) ($l['offre_nom'] ?? ''), 'depot' => (string) ($l['depot'] ?? ''),
        'point' => ($l['point'] ?? null) ?: null, 'colis' => array_values((array) json_decode((string) $l['colis'], true)),
        'assure' => (bool) $l['assure'], 'valeur' => isset($l['valeur']) ? (float) $l['valeur'] : null,
        'prix_ht' => isset($l['prix_ht']) ? (float) $l['prix_ht'] : null, 'assurance_ht' => isset($l['assurance_ht']) ? (float) $l['assurance_ht'] : null,
        'cree_le' => (string) $l['cree_le'], 'cree_par' => (string) $l['cree_par'],
        'pdf' => array_values(array_filter((array) json_decode((string) ($l['pdf'] ?? ''), true), 'is_string')),
        'recu_le' => $l['recu_le'] ?: null, 'envoye_le' => $l['envoye_le'] ?: null, 'annule_le' => $l['annule_le'] ?: null,
        'relu_le' => $l['relu_le'] ?: null, 'erreur' => (string) ($l['erreur'] ?? ''),
    ];
}

function lire_etiquette(string $id): ?array
{
    $q = bd()->prepare('SELECT * FROM espace_etiquettes WHERE id = ?');
    $q->execute([$id]);
    $l = $q->fetch();
    return $l ? etiquette_depuis_ligne($l) : null;
}


function etiquettes_des_envois(array $ids): array
{
    $r = [];
    foreach (array_chunk(array_values(array_unique($ids)), 200) as $lot) {
        $q = bd()->prepare('SELECT * FROM espace_etiquettes WHERE envoi IN (' . implode(',', array_fill(0, count($lot), '?')) . ') ORDER BY cree_le DESC');
        $q->execute($lot);
        foreach ($q->fetchAll() as $l) $r[$l['envoi']][] = etiquette_depuis_ligne($l);
    }
    return $r;
}


function etiquette_active(string $envoi): ?array
{
    foreach (etiquettes_des_envois([$envoi])[$envoi] ?? [] as $et) if (!$et['annule_le']) return $et;
    return null;
}


function etiquette_pour_malik(array $et): array
{
    unset($et['envoi']);
    $et['offre_nom'] = $et['offre_nom'] ?: (BOXTAL_OFFRES[$et['offre']] ?? $et['offre']);
    $et['pages'] = count($et['pdf']);
    unset($et['pdf']);
    return $et;
}


function boxtal_lire_colis($x, array $e): ?array
{
    if (!is_array($x) || count($x) !== count($e['colis'])) return null;
    $r = [];
    foreach (array_values($x) as $i => $c) {
        $poids = is_array($c) && is_numeric($c['poids'] ?? null) ? round((float) $c['poids'], 3) : 0.0;
        $dim = is_array($c) ? boxtal_lire_dimensions($c['dimensions'] ?? null) : null;
        if ($poids < 0.1 || $poids > 30 || !$dim) return null;
        $r[] = ['poids' => $poids, 'dimensions' => $dim];
    }
    return $r;
}


function boxtal_commander(array $e, array $b, string $par): array
{
    $r = boxtal_reglage();
    if (!$r || empty($r['dest']) || empty($r['contenu'])) return [null, 'boxtal_pas_pret'];
    if (($e['transport'] ?? '') === 'vendeur') return [null, 'boxtal_vendeur'];
    if ($e['recu_le'] || $e['pese_le'] || $e['paye_le']) return [null, 'boxtal_trop_tard'];
    if (etiquette_active($e['id'])) return [null, 'boxtal_deja'];
    $c = lire_compte($e['compte']);
    if (!$c || $c['archive_le']) return [null, 'introuvable'];


    if (($r['mode'] ?? 'test') !== 'prod' && !est_test($c)) return [null, 'boxtal_essai_reel'];
    $tel = numero_international((string) $c['telephone']);
    if (!$tel) return [null, 'boxtal_telephone'];
    if ($c['adresse'] === '' || $c['ville'] === '' || !preg_match('/^\d{5}$/', (string) $c['cp'])) return [null, 'boxtal_adresse'];

    $code = (string) ($b['offre'] ?? '');
    $offre = isset(BOXTAL_OFFRES[$code]) || (!empty($r['v1']['cle']) && preg_match('/^[A-Z]{4}-[A-Za-z0-9]{2,60}$/', $code)) ? $code : (string) ($r['offre'] ?? BOXTAL_OFFRE_DEFAUT);
    $op = substr($offre, 0, 4);
    $nomOffre = BOXTAL_OFFRES[$offre] ?? (texte($b['offre_nom'] ?? null, 100) ?: $offre);
    $depot = in_array($b['depot'] ?? '', ['DROPOFF_POINT', 'POST_OFFICE'], true) ? (string) $b['depot'] : ($op === 'POFR' ? 'POST_OFFICE' : '');

    $point = null;
    if (($b['livraison'] ?? '') === 'PICKUP_POINT') {
        $point = $r['points'][$op]['code'] ?? null;
        if (!$point) return [null, 'boxtal_point'];
    }
    $colis = boxtal_lire_colis($b['colis'] ?? null, $e);
    if (!$colis) return [null, 'boxtal_colis'];
    $assure = (bool) ($b['assure'] ?? true);
    if (boxtal_commandes_du_jour() >= BOXTAL_COMMANDES_PAR_JOUR) return [null, 'boxtal_trop'];
    $d = $r['dest'];
    $pro = ($c['profil'] ?? '') === 'professionnel' && trim((string) $c['entreprise']) !== '';
    $contact = fn (string $prenom, string $nom, string $email, string $tel, string $societe) => array_filter([
        'firstName' => coupe($prenom, 35), 'lastName' => coupe($nom, 35), 'email' => $email, 'phone' => '+' . $tel,
        'company' => $societe !== '' ? coupe($societe, 35) : null], fn ($v) => $v !== null);
    $lieu = fn (string $rue, string $cp, string $ville) => ['street' => coupe($rue, 80), 'postalCode' => $cp, 'city' => coupe($ville, 40), 'countryIsoCode' => 'FR'];
    $prix = (float) ($e['prix_kg'] ?? 0);
    $valeur = 0.0;
    $paquets = [];
    foreach ($colis as $i => $p) {

        $v = round(((float) ($e['colis'][$i]['poids'] ?? 0)) * $prix, 2);
        $valeur += $v;
        $paquets[] = ['type' => 'PARCEL', 'weight' => $p['poids'], 'length' => $p['dimensions'][0], 'width' => $p['dimensions'][1],
            'height' => $p['dimensions'][2], 'value' => ['value' => $v, 'currency' => 'EUR'],
            'content' => ['id' => (string) $r['contenu'], 'description' => BOXTAL_CONTENU_TEXTE], 'externalId' => $e['reference'] . '-' . ($i + 1)];
    }
    $deja = count(etiquettes_des_envois([$e['id']])[$e['id']] ?? []);
    $corps = [
        'insured' => $assure, 'labelType' => 'PDF_A4', 'shippingOfferCode' => $offre,
        'shipment' => [
            'externalId' => $e['reference'] . ($deja ? '-' . ($deja + 1) : ''),
            'fromAddress' => ['type' => $pro ? 'BUSINESS' : 'RESIDENTIAL',
                'contact' => $contact((string) $c['prenom'], (string) $c['nom'], (string) $c['email'], $tel, $pro ? (string) $c['entreprise'] : ''),
                'location' => $lieu((string) $c['adresse'], (string) $c['cp'], (string) $c['ville'])],
            'toAddress' => ['type' => 'BUSINESS', 'contact' => $contact($d['prenom'], $d['nom'], $d['email'], $d['telephone'], 'Ain Recycling'),
                'location' => $lieu($d['adresse'], $d['cp'], $d['ville'])],
            'packages' => $paquets,
        ] + ($point ? ['pickupPointCode' => (string) $point] : []),
    ];
    [$code, $json] = boxtal_appel($r, 'POST', '/shipping/v3.1/shipping-order', $corps);
    $ordre = is_array($json['content'] ?? null) ? $json['content'] : [];
    if ($code < 200 || $code >= 300 || !is_scalar($ordre['id'] ?? null)) {
        journaliser('Boxtal : commande refusée pour ' . $e['reference'] . ' (' . $code . ' ' . boxtal_erreur($json, $code) . ')');
        return [null, 'boxtal_commande:' . boxtal_erreur($json, $code)];
    }
    $euros = fn ($m) => is_array($m) && is_numeric($m['value'] ?? null) ? round((float) $m['value'], 2) : null;


    $assureDemande = $assure;
    $assuranceHt = $assure ? $euros($ordre['insurancePriceExclTax'] ?? null) : null;
    if ($assuranceHt !== null && $assuranceHt <= 0) $assure = false;
    $et = ['id' => uuid(), 'envoi' => $e['id'], 'commande' => coupe((string) $ordre['id'], 60), 'mode' => (string) $r['mode'], 'offre' => $offre,
        'offre_nom' => coupe($nomOffre, 120), 'depot' => $depot, 'point' => $point,
        'colis' => $colis, 'assure' => $assure, 'valeur' => round($valeur, 2), 'prix_ht' => $euros($ordre['deliveryPriceExclTax'] ?? null),
        'assurance_ht' => $assuranceHt, 'cree_le' => iso(), 'cree_par' => coupe($par, 60)];
    bd()->prepare('INSERT INTO espace_etiquettes (id, envoi, commande, mode, offre, offre_nom, depot, point, colis, assure, valeur, prix_ht, assurance_ht, cree_le, cree_par)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$et['id'], $et['envoi'], $et['commande'], $et['mode'], $et['offre'],
        $et['offre_nom'], $et['depot'] ?: null, $et['point'],
        json_encode($colis), $assure ? 1 : 0, $et['valeur'], $et['prix_ht'], $et['assurance_ht'], $et['cree_le'], $et['cree_par']]);

    ecrire_reglage_site('boxtal', ['offre' => $offre, 'dimensions' => $colis[0]['dimensions'], 'assure' => $assureDemande] + $r, $par);

    $id = $et['id'];
    $attente = mode_essai() ? max(0, (int) reglage('boxtal_attente', 8)) : 8;
    apres_reponse(function () use ($id, $attente) {
        sleep($attente);
        $x = lire_etiquette($id);
        if ($x && !$x['recu_le'] && !$x['annule_le']) boxtal_relire($x);
    });
    return [lire_etiquette($et['id']), ''];
}



function boxtal_relire(array $et): string
{
    $r = boxtal_reglage();
    if (!$r) return 'boxtal_pas_pret';
    if ($et['relu_le'] && ms() - strtotime($et['relu_le']) * 1000 < 20000) return 'boxtal_patience';
    bd()->prepare('UPDATE espace_etiquettes SET relu_le = ? WHERE id = ?')->execute([iso(), $et['id']]);
    [$code, $json] = boxtal_appel($r, 'GET', '/shipping/v3.1/shipping-order/' . rawurlencode($et['commande']) . '/shipping-document');
    $docs = $json['documents'] ?? ($json['content']['documents'] ?? ($json['content'] ?? null));
    if ($code === 200 && is_array($docs) && $docs) return boxtal_documents($et, $docs);
    if ($code === 200 || $code === 404 || $code === 422) return 'boxtal_pas_encore';
    return 'boxtal_reponse';
}


function boxtal_adresses_etiquettes(array $docs, string $mode): array
{
    $hotes = ['boxtal.com', 'boxtal.build'];
    $essai = mode_essai() ? (string) parse_url((string) reglage('boxtal_url', ''), PHP_URL_HOST) : '';
    $r = [];
    foreach ($docs as $d) {
        if (!is_array($d) || ($d['type'] ?? '') !== 'LABEL' || !is_string($d['url'] ?? null)) continue;
        $u = parse_url($d['url']);
        $hote = strtolower((string) ($u['host'] ?? ''));
        $bon = $essai !== '' ? $hote === $essai : (($u['scheme'] ?? '') === 'https' && array_filter($hotes, fn ($h) => $hote === $h || str_ends_with($hote, '.' . $h)));
        if ($bon) $r[] = $d['url'];
    }
    return array_slice(array_values(array_unique($r)), 0, 6);
}




function boxtal_documents(array $et, array $docs): string
{
    if ($et['annule_le']) return '';
    $urls = boxtal_adresses_etiquettes($docs, $et['mode']);
    if (!$urls) return 'boxtal_pas_encore';
    $prise = bd()->prepare('UPDATE espace_etiquettes SET recu_le = ? WHERE id = ? AND recu_le IS NULL AND annule_le IS NULL');
    $prise->execute([iso(), $et['id']]);
    if ($prise->rowCount() !== 1) return '';
    $noms = [];
    $pdfs = [];
    try {
        foreach ($urls as $i => $u) {
            $octets = boxtal_telecharger($u);
            if ($octets === null) throw new RuntimeException('étiquette illisible');
            $nom = $et['id'] . '-' . ($i + 1) . '.pdf.chiffre';
            $d = dossier_etiquettes();
            if (@file_put_contents("$d/$nom", chiffrer_octets($octets), LOCK_EX) === false) throw new RuntimeException('étiquette pas rangée');
            $noms[] = $nom;
            $pdfs[] = $octets;
        }
    } catch (Throwable $x) {

        bd()->prepare('UPDATE espace_etiquettes SET recu_le = NULL, erreur = ? WHERE id = ?')->execute([coupe(resume_erreur($x), 200), $et['id']]);
        foreach ($noms as $n) @unlink(dossier_etiquettes() . "/$n");
        journaliser('Boxtal : étiquette ' . $et['commande'] . ' pas reçue (' . resume_erreur($x) . ')');
        return 'boxtal_pdf';
    }
    bd()->prepare('UPDATE espace_etiquettes SET pdf = ?, erreur = NULL WHERE id = ?')->execute([json_encode($noms), $et['id']]);
    return boxtal_envoyer_au_client(lire_etiquette($et['id']), $pdfs);
}


function boxtal_telecharger(string $url): ?string
{
    $ch = curl_init($url);
    $recu = '';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_WRITEFUNCTION => function ($ch, $bout) use (&$recu) {
            $recu .= $bout;
            return strlen($recu) > BOXTAL_PDF_MAX ? 0 : strlen($bout);
        }]);
    $ok = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    return $ok !== false && $code === 200 && str_starts_with($recu, '%PDF-') ? $recu : null;
}

function dossier_etiquettes(): string
{
    $d = prive() . '/etiquettes';
    if (!is_dir($d)) @mkdir($d, 0700, true);
    return $d;
}


function pdfs_etiquette(array $et): array
{
    $r = [];
    foreach ($et['pdf'] as $nom) {
        if (!preg_match('/^[0-9a-f-]{36}-\d\.pdf\.chiffre$/', $nom)) continue;
        $brut = @file_get_contents(dossier_etiquettes() . "/$nom");
        $clair = is_string($brut) ? dechiffrer_octets($brut) : null;
        if (is_string($clair) && str_starts_with($clair, '%PDF-')) $r[] = $clair;
    }
    return $r;
}



function boxtal_envoyer_au_client(?array $et, ?array $pdfs = null): string
{
    if (!$et || $et['annule_le']) return '';
    $e = lire_envoi($et['envoi']);
    $c = $e ? lire_compte($e['compte']) : null;
    if (!$e || !$c) return 'introuvable';
    $pdfs ??= pdfs_etiquette($et);
    if (!$pdfs) return 'boxtal_pdf';
    try {
        mail_etiquette($c, $e, $pdfs, substr($et['offre'], 0, 4));
    } catch (Throwable $x) {
        bd()->prepare('UPDATE espace_etiquettes SET erreur = ? WHERE id = ?')->execute(['e-mail pas parti', $et['id']]);
        journaliser('Boxtal : e-mail de l\'étiquette ' . $e['reference'] . ' pas parti (' . resume_erreur($x) . ')');
        return 'boxtal_mail';
    }
    bd()->prepare('UPDATE espace_etiquettes SET envoye_le = ?, erreur = NULL WHERE id = ?')->execute([iso(), $et['id']]);
    marquer_envoi($e['id'], 'traite', $et['mode'] === 'main' ? 'étiquette déposée' : 'Boxtal');
    return '';
}



function boxtal_annuler(array $et, string $par): string
{
    if ($et['annule_le']) return '';
    $e = lire_envoi($et['envoi']);
    if ($e && ($e['recu_le'] || $e['pese_le'] || $e['paye_le'])) return 'boxtal_trop_tard';
    $r = boxtal_reglage();
    if (!$r) return 'boxtal_pas_pret';
    if ($r['mode'] !== $et['mode']) return 'boxtal_autre_mode';
    [$code, $json] = boxtal_appel($r, 'DELETE', '/shipping/v3.1/shipping-order/' . rawurlencode($et['commande']));
    if ($code === 400) return 'boxtal_annulation_refusee';
    if ($code < 200 || $code >= 300) return 'boxtal_commande:' . boxtal_erreur($json, $code);
    bd()->prepare('UPDATE espace_etiquettes SET annule_le = ? WHERE id = ?')->execute([iso(), $et['id']]);
    foreach ($et['pdf'] as $nom) if (preg_match('/^[0-9a-f-]{36}-\d\.pdf\.chiffre$/', $nom)) @unlink(dossier_etiquettes() . "/$nom");
    if ($e && $e['traite_le'] && $e['traite_par'] === 'Boxtal') marquer_envoi($e['id'], 'remettre', coupe($par, 60));
    return '';
}





const TRANSPORTEURS_DEPOSES = ['CHRP' => 'Chronopost', 'MONR' => 'Mondial Relay', 'POFR' => 'Colissimo', 'UPSE' => 'UPS', 'COPR' => 'Colis Privé', 'SOGP' => 'Relais Colis', '' => ''];




function etiquette_deposer(array $e, array $fichiers, string $transporteur, string $par): array
{
    if (($e['transport'] ?? '') === 'vendeur') return [null, 'boxtal_vendeur'];
    if ($e['recu_le'] || $e['pese_le'] || $e['paye_le']) return [null, 'boxtal_trop_tard'];
    if (etiquette_active($e['id'])) return [null, 'boxtal_deja'];
    if (!$fichiers || count($fichiers) > 6) return [null, 'etiquette_pdf'];
    foreach ($fichiers as $f) if (!is_string($f) || strlen($f) > BOXTAL_PDF_MAX || !str_starts_with($f, '%PDF-')) return [null, 'etiquette_pdf'];
    if (!array_key_exists($transporteur, TRANSPORTEURS_DEPOSES)) $transporteur = '';
    $id = uuid();
    $noms = [];
    foreach (array_values($fichiers) as $i => $f) {
        $nom = $id . '-' . ($i + 1) . '.pdf.chiffre';
        if (@file_put_contents(dossier_etiquettes() . "/$nom", chiffrer_octets($f), LOCK_EX) === false) {
            foreach ($noms as $n) @unlink(dossier_etiquettes() . "/$n");
            return [null, 'boxtal_pdf'];
        }
        $noms[] = $nom;
    }
    $nomOffre = 'Étiquette déposée' . (TRANSPORTEURS_DEPOSES[$transporteur] !== '' ? ' (' . TRANSPORTEURS_DEPOSES[$transporteur] . ')' : '');
    bd()->prepare('INSERT INTO espace_etiquettes (id, envoi, commande, mode, offre, offre_nom, colis, assure, cree_le, cree_par, recu_le, pdf)
        VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)')->execute([$id, $e['id'], 'depot-' . $id, 'main', $transporteur, $nomOffre, '[]', iso(), coupe($par, 60), iso(), json_encode($noms)]);
    return [lire_etiquette($id), boxtal_envoyer_au_client(lire_etiquette($id), array_values($fichiers))];
}



function etiquette_retirer(array $et, string $par): string
{
    if ($et['annule_le']) return '';
    $e = lire_envoi($et['envoi']);
    if ($e && ($e['recu_le'] || $e['pese_le'] || $e['paye_le'])) return 'boxtal_trop_tard';
    bd()->prepare('UPDATE espace_etiquettes SET annule_le = ? WHERE id = ?')->execute([iso(), $et['id']]);
    foreach ($et['pdf'] as $nom) if (preg_match('/^[0-9a-f-]{36}-\d\.pdf\.chiffre$/', $nom)) @unlink(dossier_etiquettes() . "/$nom");
    if ($e && $e['traite_le'] && in_array($e['traite_par'], ['Boxtal', 'étiquette déposée'], true)) marquer_envoi($e['id'], 'remettre', coupe($par, 60));
    return '';
}




function boxtal_evenement(string $corps, string $signature): int
{
    $r = boxtal_reglage();
    $cle = $r && !empty($r['webhook']['secret']) ? dechiffrer((string) $r['webhook']['secret']) : null;
    if ($cle === null || $corps === '') return 401;
    $sig = trim($signature);
    if (str_starts_with(strtolower($sig), 'sha256=')) $sig = substr($sig, 7);
    $brut = hash_hmac('sha256', $corps, $cle, true);
    if (!hash_equals(bin2hex($brut), strtolower($sig)) && !hash_equals(base64_encode($brut), $sig)) return 401;
    $j = json_decode($corps, true);
    if (!is_array($j)) return 400;
    if (($j['type'] ?? '') !== 'DOCUMENT_CREATED') return 200;
    $q = bd()->prepare('SELECT * FROM espace_etiquettes WHERE commande = ? AND mode = ? ORDER BY cree_le DESC LIMIT 1');
    $q->execute([(string) ($j['shippingOrderId'] ?? ''), (string) $r['mode']]);
    $l = $q->fetch();
    if (!$l) return 200;
    $et = etiquette_depuis_ligne($l);
    $docs = $j['payload']['documents'] ?? ($j['content'] ?? []);
    if (!$et['recu_le'] && !$et['annule_le'] && is_array($docs)) apres_reponse(fn () => boxtal_documents($et, $docs));
    return 200;
}


function effacer_vieilles_etiquettes(): void
{
    $q = bd()->prepare('SELECT id, pdf FROM espace_etiquettes WHERE cree_le < ? AND pdf IS NOT NULL');
    $q->execute([iso(ms() - 90 * 86400000)]);
    foreach ($q->fetchAll() as $l) {
        foreach ((array) json_decode((string) $l['pdf'], true) as $nom) {
            if (is_string($nom) && preg_match('/^[0-9a-f-]{36}-\d\.pdf\.chiffre$/', $nom)) @unlink(dossier_etiquettes() . "/$nom");
        }
        bd()->prepare('UPDATE espace_etiquettes SET pdf = NULL WHERE id = ?')->execute([$l['id']]);
    }
}



function effacer_etiquettes_de(string $par, string $id): void
{
    $sql = $par === 'compte'
        ? 'SELECT t.id, t.pdf FROM espace_etiquettes t JOIN espace_envois e ON e.id = t.envoi WHERE e.compte = ?'
        : 'SELECT id, pdf FROM espace_etiquettes WHERE envoi = ?';
    $q = bd()->prepare($sql);
    $q->execute([$id]);
    foreach ($q->fetchAll() as $l) {
        foreach ((array) json_decode((string) ($l['pdf'] ?? ''), true) as $nom) {
            if (is_string($nom) && preg_match('/^[0-9a-f-]{36}-\d\.pdf\.chiffre$/', $nom)) @unlink(dossier_etiquettes() . "/$nom");
        }
        bd()->prepare('DELETE FROM espace_etiquettes WHERE id = ?')->execute([$l['id']]);
    }
}


function etiquette_a_telecharger(string $envoi): ?array
{
    $et = etiquette_active($envoi);
    return $et && $et['envoye_le'] && $et['pdf'] ? $et : null;
}


function servir_pdf(string $octets, string $nom): void
{
    http_response_code(200);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '', $nom) . '"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . strlen($octets));
    echo $octets;
    exit;
}
