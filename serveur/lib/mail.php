<?php
declare(strict_types=1);

require_once __DIR__ . '/base.php';







function echapper(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}



function noter_mail(?string $envoi, string $sujet): void
{
    if ($envoi === null || $envoi === '') return;
    try {
        bd()->prepare('INSERT INTO site_mails (id, envoi, le, objet) VALUES (?, ?, ?, ?)')->execute([uuid(), $envoi, iso(), coupe($sujet, 200)]);
    } catch (Throwable $e) {
        journaliser('e-mail non noté : ' . resume_erreur($e));
    }
}


function envoyer_mail(string $a, string $sujet, string $html, string $texte, array $cci = [], array $entetes = [], array $pieces = [], ?string $envoi = null): void
{
    if (mode_essai()) {
        $d = prive() . '/journal';
        if (!is_dir($d)) @mkdir($d, 0700, true);
        $ligne = '[' . iso() . "] à $a : $sujet" . ($pieces ? ' (' . count($pieces) . ' pièce(s) jointe(s))' : '') . "\n$texte\n----\n";
        @file_put_contents("$d/mails.log", $ligne, FILE_APPEND | LOCK_EX);

        @file_put_contents("$d/dernier-mail.html", $html, LOCK_EX);
        error_log("[essai, rien n'est parti] mail à $a : $sujet | " . str_replace("\n", ' | ', $texte));
        noter_mail($envoi, $sujet);
        return;
    }
    $cle = (string) reglage('resend_cle', '');
    if ($cle === '') throw new RuntimeException('clé Resend absente');
    $corps = [
        'from' => (string) reglage('expediteur', 'Ain Recycling <contact@ainrecycling.com>'),
        'to' => [trim($a)],
        'subject' => $sujet,
        'html' => $html,
        'text' => $texte,
    ];
    if ($cci) $corps['bcc'] = array_values($cci);
    if ($entetes) $corps['headers'] = $entetes;
    if ($pieces) $corps['attachments'] = $pieces;
    $ch = curl_init('https://api.resend.com/emails');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cle, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    $r = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($r === false || $code < 200 || $code >= 300) {
        throw new RuntimeException('mail non parti (' . $code . ' ' . curl_error($ch) . ' ' . coupe((string) $r, 200) . ')');
    }
    noter_mail($envoi, $sujet);
}


function adresse_site(): string
{
    return rtrim((string) reglage('adresse_site', 'https://ainrecycling.com'), '/');
}


function lien_page(string $langue, string $page = ''): string
{
    return adresse_site() . '/' . ($langue === 'fr' ? '' : $langue . '/') . $page;
}

const MOIS = [
    'fr' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
    'de' => ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'],
    'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    'it' => ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
    'es' => ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
];


function date_longue(string $ymd, string $langue): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return $ymd;
    $j = (int) $m[3];
    $mois = (MOIS[$langue] ?? MOIS['fr'])[(int) $m[2] - 1];
    switch ($langue) {
        case 'de': return "$j. $mois {$m[1]}";
        case 'es': return "$j de $mois de {$m[1]}";
        case 'fr': return ($j === 1 ? '1er' : (string) $j) . " $mois {$m[1]}";
        default: return "$j $mois {$m[1]}";
    }
}


function kg_texte(float $kg, string $langue = 'fr', int $decimales = 1): string
{
    $s = rtrim(rtrim(number_format($kg, $decimales, '.', ''), '0'), '.');
    return $langue === 'en' ? $s : str_replace('.', ',', $s);
}


function montant_texte(float $m, string $langue = 'fr'): string
{
    return $langue === 'en' ? number_format($m, 2, '.', ',') : number_format($m, 2, ',', " ");
}


function prix_texte(float $prix, string $langue = 'fr'): string
{
    $s = rtrim(rtrim(number_format($prix, 2, '.', ''), '0'), '.');
    return $langue === 'en' ? $s : str_replace('.', ',', $s);
}


function deux_points(string $langue): string
{
    return $langue === 'fr' ? ' : ' : ': ';
}


const PIED_MAIL = [
    'fr' => ['SASU au capital de 1 000 €', 'TVA', 'Rachat de carbure de tungstène'],
    'de' => ['SASU mit einem Kapital von 1 000 €', 'USt-IdNr.', 'Ankauf von Wolframkarbid'],
    'en' => ['SASU with a share capital of 1 000 €', 'VAT', 'Tungsten carbide buyer'],
    'it' => ['SASU con capitale sociale di 1 000 €', 'P. IVA', 'Acquisto di carburo di tungsteno'],
    'es' => ['SASU con un capital social de 1 000 €', 'IVA', 'Compra de carburo de tungsteno'],
];


function bouton_mail(string $texte, string $lien): string
{
    return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0 6px"><tr>'
        . '<td bgcolor="#0e3c8a" style="border-radius:10px">'
        . '<a href="' . echapper($lien) . '" style="display:inline-block;padding:13px 22px;font-family:Arial,sans-serif;font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:10px">'
        . echapper($texte) . '</a></td></tr></table>';
}


function mail_cadre(string $langue, string $contenu, string $bas = ''): string
{
    $p = PIED_MAIL[$langue] ?? PIED_MAIL['fr'];
    $tel = '+33 7 61 11 95 23';
    $site = adresse_site();
    return '<!doctype html><html lang="' . echapper($langue) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light only"><title>Ain Recycling</title></head>'
        . '<body style="margin:0;padding:0;background:#f2f5f4">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f2f5f4"><tr><td align="center" style="padding:18px 10px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background:#ffffff;border:1px solid #e0e7e3;border-radius:14px">'
        . '<tr><td style="padding:16px 22px 14px;border-bottom:3px solid #0e3c8a">'
        . '<a href="' . echapper($site . '/') . '"><img src="https://ainrecycling.com/logo.png" width="152" height="32" alt="Ain Recycling" style="display:block;border:0;height:32px;width:152px"></a></td></tr>'
        . '<tr><td style="padding:22px;font-family:Arial,sans-serif;font-size:16px;line-height:1.5;color:#0b1526">' . $contenu . '</td></tr>'
        . '<tr><td style="padding:14px 22px;border-top:1px solid #e6eaf0;background:#f7f9fb;border-radius:0 0 14px 14px;font-family:Arial,sans-serif;font-size:12px;line-height:1.55;color:#556070">'
        . '<b style="color:#0b1526">Ain Recycling</b> · ' . echapper($p[2]) . '<br>'
        . '1 rue des Prairies, 01460 Port, France · ' . $tel . ' · <a href="mailto:contact@ainrecycling.com" style="color:#0e3c8a">contact@ainrecycling.com</a><br>'
        . echapper($p[0]) . ' · SIRET 132 041 039 00018 · RCS Bourg-en-Bresse · ' . echapper($p[1]) . ' FR58132041039'
        . '</td></tr></table>'
        . ($bas !== '' ? '<p style="max-width:560px;margin:12px auto 0;font-family:Arial,sans-serif;font-size:12px;line-height:1.5;color:#667085">' . $bas . '</p>' : '')
        . '</td></tr></table></body></html>';
}


function pied_texte(string $langue): string
{
    $p = PIED_MAIL[$langue] ?? PIED_MAIL['fr'];
    $tel = '+33 7 61 11 95 23';
    return "--\nAin Recycling · " . $p[2] . "\n1 rue des Prairies, 01460 Port, France · $tel · contact@ainrecycling.com\n"
        . $p[0] . ' · SIRET 132 041 039 00018 · RCS Bourg-en-Bresse · ' . $p[1] . ' FR58132041039';
}


const MAIL_CODE = [
    'fr' => ['Votre code de connexion Ain Recycling', "Votre code pour votre compte Ain Recycling : ", "Il est valable 10 minutes. Si vous n'avez rien demandé, ignorez ce message."],
    'de' => ['Ihr Anmeldecode für Ain Recycling', 'Ihr Code für Ihr Konto bei Ain Recycling: ', 'Er ist 10 Minuten gültig. Wenn Sie nichts angefordert haben, ignorieren Sie diese Nachricht.'],
    'en' => ['Your Ain Recycling login code', 'Your code for your Ain Recycling account: ', 'It is valid for 10 minutes. If you did not ask for it, please ignore this message.'],
    'it' => ['Il vostro codice di accesso Ain Recycling', "Il vostro codice per il vostro account Ain Recycling: ", 'È valido 10 minuti. Se non avete richiesto nulla, ignorate questo messaggio.'],
    'es' => ['Su código de acceso a Ain Recycling', 'Su código para su cuenta de Ain Recycling: ', 'Es válido durante 10 minutos. Si no ha solicitado nada, ignore este mensaje.'],
];



function mail_code(string $email, string $code, string $langue, string $espace, ?string $lien = null): void
{
    $gestion = $espace === 'gestion';
    $m = $gestion
        ? ['Code pour la page des demandes du site', 'Votre code pour voir les demandes du site Ain Recycling : ', "Il est valable 10 minutes. Si vous n'avez rien demandé, ne le donnez à personne."]
        : (MAIL_CODE[$langue] ?? MAIL_CODE['fr']);
    $langue = $gestion ? 'fr' : $langue;
    $moitie = intdiv(strlen($code), 2);
    $lisible = substr($code, 0, $moitie) . ' ' . substr($code, $moitie);

    $url = $lien && !$gestion ? lien_page($langue, 'espace-client.html') . '?lien=' . $lien : '';
    $l = MAIL_LIEN[$langue] ?? MAIL_LIEN['fr'];
    $contenu = '<p style="margin:0 0 6px">' . echapper(rtrim($m[1], ' :')) . '</p>'
        . ($url ? bouton_mail($l[0], $url) . '<p style="margin:16px 0 0;color:#475467;font-size:14px">' . echapper($l[1]) . '</p>' : '')
        . '<p style="margin:14px 0;font-family:\'Courier New\',monospace;font-size:34px;font-weight:bold;letter-spacing:6px;color:#0e3c8a">' . $lisible . '</p>'
        . '<p style="margin:0;color:#475467;font-size:14px">' . echapper($url ? $l[2] : $m[2]) . '</p>';
    envoyer_mail($email, $m[0], mail_cadre($langue, $contenu),
        $m[1] . $lisible . "\n\n" . ($url ? $l[0] . deux_points($langue) . $url . "\n\n" . $l[2] : $m[2]) . "\n\n" . pied_texte($langue));
}


const MAIL_ENVOI = [
    'fr' => [
        'sujet' => "Votre demande d'envoi {ref} est bien reçue", 'bonjour' => 'Bonjour {prenom}, votre demande est bien reçue.',
        'ref' => 'Votre référence', 'detail' => '{n} colis · {kg} kg environ · {paiement}', 'virement' => 'virement', 'cheque' => 'chèque',
        'garanti' => "Prix garanti : {prix} €/kg jusqu'au {date}", 'garanti2' => 'pour un colis déposé chez le transporteur au plus tard ce jour-là.',
        'suite' => 'La suite', 'etapes' => ["{b}Étiquette prépayée{/b} par e-mail sous 24 h (jours ouvrés)", '{b}Déposez{/b} le colis, avec le bordereau dedans',
            '{b}Pesée filmée{/b} à réception : le colis fermé (poids brut), puis le carbure seul (poids net)', '{b}Paiement{/b} sous 48 h (jours ouvrés) après votre accord sur le poids, par {paiement}'],
        'bouton' => 'Voir ma demande', 'note' => "Glissez dans chaque colis le bordereau (à imprimer depuis votre compte) ou un papier avec la référence {ref}.",
    ],
    'de' => [
        'sujet' => 'Ihre Versandanfrage {ref} ist eingegangen', 'bonjour' => 'Guten Tag {prenom}, Ihre Anfrage ist eingegangen.',
        'ref' => 'Ihre Referenz', 'detail' => '{n} Paket(e) · etwa {kg} kg · {paiement}', 'virement' => 'Überweisung', 'cheque' => 'Scheck',
        'garanti' => 'Garantierter Preis: {prix} €/kg bis zum {date}', 'garanti2' => 'für ein Paket, das spätestens an diesem Tag beim Versanddienst abgegeben wird.',
        'suite' => 'Wie es weitergeht', 'etapes' => ['{b}Vorausbezahltes Etikett{/b} per E-Mail innerhalb von 24 Stunden (Werktage)', '{b}Geben Sie{/b} das Paket ab, mit dem Begleitschein darin',
            '{b}Gefilmtes Wiegen{/b} bei Eingang: das geschlossene Paket (Bruttogewicht), dann das Hartmetall allein (Nettogewicht)', '{b}Zahlung{/b} innerhalb von 48 Stunden (Werktage) nach Ihrer Zustimmung zum Gewicht, per {paiement}'],
        'bouton' => 'Meine Anfrage ansehen', 'note' => 'Legen Sie in jedes Paket den Begleitschein (in Ihrem Konto auszudrucken) oder einen Zettel mit der Referenz {ref}.',
    ],
    'en' => [
        'sujet' => 'Your shipping request {ref} has been received', 'bonjour' => 'Hello {prenom}, your request has been received.',
        'ref' => 'Your reference', 'detail' => '{n} parcel(s) · about {kg} kg · {paiement}', 'virement' => 'bank transfer', 'cheque' => 'cheque',
        'garanti' => 'Guaranteed price: {prix} €/kg until {date}', 'garanti2' => 'for a parcel handed to the carrier by that day at the latest.',
        'suite' => 'What happens next', 'etapes' => ['{b}Prepaid label{/b} by email within 24 hours (working days)', '{b}Drop off{/b} the parcel, with the slip inside',
            '{b}Filmed weighing{/b} on arrival: the closed parcel (gross weight), then the carbide alone (net weight)', '{b}Payment{/b} within 48 hours (working days) after you agree to the weight, by {paiement}'],
        'bouton' => 'View my request', 'note' => 'Put the slip (to print from your account) or a note with the reference {ref} in each parcel.',
    ],
    'it' => [
        'sujet' => 'La vostra richiesta di spedizione {ref} è stata ricevuta', 'bonjour' => 'Buongiorno {prenom}, la vostra richiesta è stata ricevuta.',
        'ref' => 'Il vostro riferimento', 'detail' => '{n} pacco/pacchi · circa {kg} kg · {paiement}', 'virement' => 'bonifico', 'cheque' => 'assegno',
        'garanti' => 'Prezzo garantito: {prix} €/kg fino al {date}', 'garanti2' => 'per un pacco consegnato al corriere entro quel giorno.',
        'suite' => 'I prossimi passi', 'etapes' => ['{b}Etichetta prepagata{/b} per e-mail entro 24 ore (giorni lavorativi)', '{b}Consegnate{/b} il pacco, con la distinta dentro',
            "{b}Pesatura filmata{/b} all'arrivo: il pacco chiuso (peso lordo), poi il metallo duro da solo (peso netto)", '{b}Pagamento{/b} entro 48 ore (giorni lavorativi) dopo il vostro accordo sul peso, con {paiement}'],
        'bouton' => 'Vedi la mia richiesta', 'note' => 'Mettete in ogni pacco la distinta (da stampare dal vostro account) o un foglio con il riferimento {ref}.',
    ],
    'es' => [
        'sujet' => 'Hemos recibido su solicitud de envío {ref}', 'bonjour' => 'Buenos días {prenom}: hemos recibido su solicitud.',
        'ref' => 'Su referencia', 'detail' => '{n} paquete(s) · unos {kg} kg · {paiement}', 'virement' => 'transferencia', 'cheque' => 'cheque',
        'garanti' => 'Precio garantizado: {prix} €/kg hasta el {date}', 'garanti2' => 'para un paquete entregado al transportista como muy tarde ese día.',
        'suite' => 'Los siguientes pasos', 'etapes' => ['{b}Etiqueta prepagada{/b} por correo electrónico en 24 horas (días laborables)', '{b}Entregue{/b} el paquete, con el albarán dentro',
            '{b}Pesaje filmado{/b} a la llegada: el paquete cerrado (peso bruto) y luego el metal duro solo (peso neto)', '{b}Pago{/b} en 48 horas (días laborables) tras su conformidad con el peso, por {paiement}'],
        'bouton' => 'Ver mi solicitud', 'note' => 'Meta en cada paquete el albarán (para imprimir desde su cuenta) o un papel con la referencia {ref}.',
    ],
];


function remplir(string $modele, array $valeurs): string
{
    return strtr($modele, array_combine(array_map(fn ($k) => '{' . $k . '}', array_keys($valeurs)), array_values($valeurs)));
}


const MAIL_CGV = [
    'fr' => 'Vous avez accepté nos conditions de vente en faisant cette demande :',
    'de' => 'Mit dieser Anfrage haben Sie unsere Verkaufsbedingungen akzeptiert (auf Französisch):',
    'en' => 'By making this request you accepted our terms of sale (in French):',
    'it' => 'Con questa richiesta avete accettato le nostre condizioni di vendita (in francese):',
    'es' => 'Con esta solicitud ha aceptado nuestras condiciones de venta (en francés):',
];



const MAIL_CGA = [
    'fr' => "Vous avez accepté nos conditions générales d'achat en faisant cette demande\u{a0}:",
    'de' => 'Mit dieser Anfrage haben Sie unsere Allgemeinen Einkaufsbedingungen akzeptiert (auf Französisch):',
    'en' => 'By making this request you accepted our general terms of purchase (in French):',
    'it' => "Con questa richiesta avete accettato le nostre condizioni generali d'acquisto (in francese):",
    'es' => 'Con esta solicitud ha aceptado nuestras condiciones generales de compra (en francés):',
];


const ADRESSE_ENVOI = 'Ain Recycling, 1 rue des Prairies, 01460 Port';
const MAIL_ENVOI_VENDEUR = [
    'fr' => ['etape1' => '{b}Expédiez{/b} votre colis à vos frais à : {adresse}. Livraison en point relais possible : demandez-nous lequel',
        'etape2' => '{b}Glissez{/b} le bordereau dans le colis, puis notez votre numéro de suivi dans votre compte',
        'garanti2' => "pour un colis remis au transporteur au plus tard ce jour-là. C'est le prix livré au dépôt : le transport est à vos frais."],
    'de' => ['etape1' => '{b}Versenden{/b} Sie Ihr Paket auf eigene Kosten an: {adresse}. Lieferung an einen Paketshop möglich: Fragen Sie uns, an welchen',
        'etape2' => '{b}Legen{/b} Sie den Begleitschein ins Paket und tragen Sie Ihre Sendungsnummer in Ihrem Konto ein',
        'garanti2' => 'für ein Paket, das spätestens an diesem Tag dem Transporteur übergeben wird. Das ist der Preis „im Lager angeliefert“: Der Transport geht auf Ihre Kosten.'],
    'en' => ['etape1' => '{b}Ship{/b} your parcel at your own expense to: {adresse}. Delivery to a pick-up point is possible: ask us which one',
        'etape2' => '{b}Put{/b} the slip inside the parcel, then enter your tracking number in your account',
        'garanti2' => 'for a parcel handed to the carrier by that day at the latest. This is the “delivered to our depot” price: shipping is at your expense.'],
    'it' => ['etape1' => '{b}Spedite{/b} il pacco a vostre spese a: {adresse}. Consegna in un punto di ritiro possibile: chiedeteci quale',
        'etape2' => '{b}Inserite{/b} la distinta nel pacco, poi indicate il numero di tracciamento nel vostro account',
        'garanti2' => 'per un pacco consegnato al corriere entro quel giorno. È il prezzo «consegnato al deposito»: il trasporto è a vostre spese.'],
    'es' => ['etape1' => '{b}Envíe{/b} su paquete por su cuenta a: {adresse}. Entrega en un punto de recogida posible: pregúntenos cuál',
        'etape2' => '{b}Meta{/b} el albarán en el paquete y anote su número de seguimiento en su cuenta',
        'garanti2' => 'para un paquete entregado al transportista como muy tarde ese día. Es el precio «entregado en el depósito»: el transporte corre por su cuenta.'],
];

function mail_envoi_recu(array $c, array $e): void
{
    $l = langue_mail($c['langue'] ?? 'fr');
    $t = MAIL_ENVOI[$l];

    if (($e['transport'] ?? '') === 'vendeur') {
        $tv = MAIL_ENVOI_VENDEUR[$l] ?? MAIL_ENVOI_VENDEUR['fr'];
        $t['etapes'] = [remplir($tv['etape1'], ['adresse' => ADRESSE_ENVOI]), $tv['etape2'], $t['etapes'][2], $t['etapes'][3]];
        $t['garanti2'] = $tv['garanti2'];
    }
    $paiement = $e['paiement'] === 'Chèque' ? $t['cheque'] : $t['virement'];
    $v = ['ref' => $e['reference'], 'prenom' => $c['prenom'], 'n' => (string) count($e['colis']), 'kg' => kg_texte((float) $e['total'], $l), 'paiement' => $paiement];
    $prix = $e['prix_kg'] ?? null;
    $garanti = $prix && !empty($e['garanti_jusqu'])
        ? remplir($t['garanti'], ['prix' => prix_texte((float) $prix, $l), 'date' => date_longue((string) $e['garanti_jusqu'], $l)]) : '';

    $pro = ($c['profil'] ?? '') === 'professionnel';
    $cgv = adresse_site() . ($pro ? '/conditions-generales-achat.html' : '/conditions-de-vente.html');
    $phraseCgv = ($pro ? MAIL_CGA : MAIL_CGV)[$l];
    $html = '<p style="margin:0 0 14px">' . echapper(remplir($t['bonjour'], $v)) . '</p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" style="border:2px solid #0e3c8a;border-radius:10px;padding:10px 12px">'
        . '<div style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#667085">' . echapper($t['ref']) . '</div>'
        . '<div style="font-family:\'Courier New\',monospace;font-size:24px;font-weight:bold;color:#0e3c8a;line-height:1.3">' . echapper($e['reference']) . '</div>'
        . '<div style="font-size:14px;color:#475467">' . echapper(remplir($t['detail'], $v)) . '</div></td></tr></table>';
    if ($garanti !== '') {
        $html .= '<p style="margin:14px 0 0;padding:10px 12px;border-radius:10px;background:#e3f3ea;color:#13704a"><b>' . echapper($garanti) . '</b>, '
            . echapper($t['garanti2']) . '</p>';
    }
    $html .= '<p style="margin:18px 0 6px;font-weight:bold">' . echapper($t['suite']) . '</p><ol style="margin:0;padding-left:22px;color:#344054">';
    foreach ($t['etapes'] as $etape) {
        $html .= '<li style="margin:0 0 6px">' . str_replace(['{b}', '{/b}'], ['<b>', '</b>'], echapper(remplir($etape, $v))) . '</li>';
    }
    $html .= '</ol>' . bouton_mail($t['bouton'], lien_page($l, 'espace-client.html'))
        . '<p style="margin:12px 0 0;font-size:14px;color:#475467">' . echapper(remplir($t['note'], $v)) . '</p>'
        . '<p style="margin:10px 0 0;font-size:12.5px;color:#667085">' . echapper($phraseCgv) . ' <a href="' . $cgv . '" style="color:#667085">' . echapper($cgv) . '</a></p>';

    $texte = [remplir($t['bonjour'], $v), $t['ref'] . deux_points($l) . $e['reference'] . ' (' . remplir($t['detail'], $v) . ')'];
    if ($garanti !== '') $texte[] = $garanti . ', ' . $t['garanti2'];
    $texte[] = $t['suite'] . "\n" . implode("\n", array_map(fn ($x, $i) => ($i + 1) . '. ' . str_replace(['{b}', '{/b}'], '', remplir($x, $v)), $t['etapes'], array_keys($t['etapes'])));
    $texte[] = $t['bouton'] . deux_points($l) . lien_page($l, 'espace-client.html');
    $texte[] = remplir($t['note'], $v);
    $texte[] = $phraseCgv . ' ' . $cgv;
    envoyer_mail($c['email'], remplir($t['sujet'], $v), mail_cadre($l, $html), implode("\n\n", $texte) . "\n\n" . pied_texte($l), [], [], [], $e['id'] ?? null);
}

function langue_mail($x): string
{
    return in_array($x, ['fr', 'de', 'en', 'it', 'es'], true) ? $x : 'fr';
}



function mail_nouvelle_demande(array $c, array $e): void
{
    $a = (string) reglage('mail_admin', '');
    if ($a === '') return;
    $personne = majuscules($c['nom']) . ' ' . $c['prenom'];
    $nom = $c['profil'] === 'professionnel' ? $c['entreprise'] . " ($personne)" : $personne;
    $quand = (new DateTime('now', new DateTimeZone('Europe/Paris')))->format('d/m/Y à H\hi');
    $lignes = [
        "Nouvelle demande d'envoi par colis sur le site : " . $e['reference'] . " (le $quand).",
        "$nom, " . $c['cp'] . ' ' . $c['ville'] . ($c['telephone'] !== '' ? ' · ' . $c['telephone'] : '') . ' · ' . $c['email'],

        implode(' · ', array_map(fn ($x) => $x['matiere'] . ' : ' . kg_texte((float) $x['poids']) . ' kg net'
            . (!empty($x['brut']) ? ', ' . kg_texte((float) $x['brut']) . ' kg brut' : '')
            . (!empty($x['taille']) ? ' (carton ' . $x['taille'] . ')' : ''), $e['colis'])),
        count($e['colis']) . ' colis · ' . kg_texte((float) $e['total']) . ' kg environ · paiement par ' . ($e['paiement'] === 'Chèque' ? 'chèque' : 'virement'),
    ];
    if (!empty($e['prix_kg']) && !empty($e['garanti_jusqu'])) {
        $lignes[] = 'Prix garanti : ' . prix_texte((float) $e['prix_kg']) . " €/kg jusqu'au " . date_longue((string) $e['garanti_jusqu'], 'fr') . '.';
    }
    if ($e['message'] !== '') $lignes[] = 'Message : « ' . $e['message'] . ' »';

    if (isset(CONNU[$e['connu'] ?? ''])) $lignes[] = 'Nous a connus par : ' . CONNU[$e['connu']];
    if (($e['transport'] ?? '') === 'vendeur') $lignes[] = 'TRANSPORT À SES FRAIS : pas d\'étiquette à envoyer. Il expédie lui-même (' . ADRESSE_ENVOI . '), au prix livré au dépôt, et notera son numéro de suivi dans son compte.';

    $test = !empty($c['test_le']);
    if ($test) array_unshift($lignes, 'ESSAI : cette demande vient de ton compte de test. Elle ne compte pas dans tes tâches, tes délais ni ton appli.');
    $lien = adresse_site() . '/gestion/#' . $e['reference'];
    $html = implode('', array_map(fn ($l) => '<p style="margin:0 0 10px">' . echapper($l) . '</p>', $lignes))
        . bouton_mail('Voir la demande', $lien)
        . '<p style="margin:10px 0 0;font-size:14px;color:#475467">Pièce d\'identité, RIB et étiquette : sur ta page des demandes.</p>';
    envoyer_mail($a, ($test ? '🧪 ESSAI · ' : '📦 ') . "Demande d'envoi " . $e['reference'] . " : $nom", mail_cadre('fr', $html), implode("\n\n", [...$lignes, "Pièce d'identité, RIB et étiquette : $lien"]));
}


const MAIL_ALERTE = [
    'fr' => [
        'sujet_ok' => 'Confirmez votre alerte prix Ain Recycling',
        'texte_ok' => 'Vous avez demandé à être prévenu quand notre prix du carbure monte. Pour confirmer, appuyez sur le bouton :',
        'bouton_ok' => 'Oui, me prévenir', 'note_ok' => "Si vous n'avez rien demandé, ignorez ce message : vous ne recevrez rien d'autre.",
        'sujet' => 'Notre prix monte : {prix} €/kg',
        'texte' => 'Bonne nouvelle : notre prix par colis passe à {prix} €/kg pour les plaquettes, forets et fraises carbure, étiquette offerte.',
        'texte2' => "Faites votre demande : le prix vous est garanti 7 jours, jusqu'à la fin du mois au plus tard.",
        'bouton' => 'Faire ma demande', 'pourquoi' => "Vous recevez cet e-mail parce que vous avez demandé l'alerte prix sur ainrecycling.com.",
        'stop' => "Ne plus recevoir l'alerte prix",
    ],
    'de' => [
        'sujet_ok' => 'Bestätigen Sie Ihren Preisalarm bei Ain Recycling',
        'texte_ok' => 'Sie möchten benachrichtigt werden, wenn unser Hartmetallpreis steigt. Zum Bestätigen tippen Sie auf die Schaltfläche:',
        'bouton_ok' => 'Ja, benachrichtigen', 'note_ok' => 'Wenn Sie nichts angefordert haben, ignorieren Sie diese Nachricht: Sie erhalten nichts weiter.',
        'sujet' => 'Unser Preis steigt: {prix} €/kg',
        'texte' => 'Gute Nachricht: Unser Preis per Paket steigt auf {prix} €/kg für Wendeschneidplatten, Bohrer und Fräser aus Hartmetall, Etikett gratis.',
        'texte2' => 'Stellen Sie Ihre Anfrage: Der Preis ist Ihnen 7 Tage garantiert, längstens bis zum Monatsende.',
        'bouton' => 'Anfrage stellen', 'pourquoi' => 'Sie erhalten diese E-Mail, weil Sie auf ainrecycling.com den Preisalarm angefordert haben.',
        'stop' => 'Preisalarm abbestellen',
    ],
    'en' => [
        'sujet_ok' => 'Confirm your Ain Recycling price alert',
        'texte_ok' => 'You asked to be told when our carbide price goes up. To confirm, tap the button:',
        'bouton_ok' => 'Yes, alert me', 'note_ok' => 'If you did not ask for this, ignore this message: you will not receive anything else.',
        'sujet' => 'Our price is going up: {prix} €/kg',
        'texte' => 'Good news: our parcel price goes up to {prix} €/kg for carbide inserts, drills and end mills, with a free label.',
        'texte2' => 'Make your request: the price is guaranteed for 7 days, until the end of the month at the latest.',
        'bouton' => 'Make my request', 'pourquoi' => 'You are receiving this email because you asked for the price alert on ainrecycling.com.',
        'stop' => 'Stop the price alert',
    ],
    'it' => [
        'sujet_ok' => 'Confermate il vostro avviso di prezzo Ain Recycling',
        'texte_ok' => 'Avete chiesto di essere avvisati quando il nostro prezzo del metallo duro sale. Per confermare, premete il pulsante:',
        'bouton_ok' => 'Sì, avvisatemi', 'note_ok' => 'Se non avete richiesto nulla, ignorate questo messaggio: non riceverete altro.',
        'sujet' => 'Il nostro prezzo sale: {prix} €/kg',
        'texte' => 'Buone notizie: il nostro prezzo con pacco sale a {prix} €/kg per inserti, punte e frese in metallo duro, con etichetta gratuita.',
        'texte2' => 'Fate la vostra richiesta: il prezzo è garantito 7 giorni, al più tardi fino alla fine del mese.',
        'bouton' => 'Fare la mia richiesta', 'pourquoi' => "Ricevete questa e-mail perché avete chiesto l'avviso di prezzo su ainrecycling.com.",
        'stop' => "Non ricevere più l'avviso di prezzo",
    ],
    'es' => [
        'sujet_ok' => 'Confirme su alerta de precio de Ain Recycling',
        'texte_ok' => 'Ha pedido que le avisemos cuando suba nuestro precio del metal duro. Para confirmar, pulse el botón:',
        'bouton_ok' => 'Sí, avisarme', 'note_ok' => 'Si no ha pedido nada, ignore este mensaje: no recibirá nada más.',
        'sujet' => 'Nuestro precio sube: {prix} €/kg',
        'texte' => 'Buenas noticias: nuestro precio por paquete sube a {prix} €/kg para plaquitas, brocas y fresas de metal duro, con etiqueta gratuita.',
        'texte2' => 'Haga su solicitud: el precio está garantizado 7 días, como máximo hasta final de mes.',
        'bouton' => 'Hacer mi solicitud', 'pourquoi' => 'Recibe este correo porque pidió la alerta de precio en ainrecycling.com.',
        'stop' => 'Dejar de recibir la alerta de precio',
    ],
];


function mail_alerte_confirmer(string $email, string $langue, string $jeton): void
{
    $l = langue_mail($langue);
    $t = MAIL_ALERTE[$l];
    $lien = lien_page($l) . '?alerte=confirmer&j=' . $jeton . '#alerte';
    $html = '<p style="margin:0">' . echapper($t['texte_ok']) . '</p>' . bouton_mail($t['bouton_ok'], $lien)
        . '<p style="margin:12px 0 0;font-size:14px;color:#475467">' . echapper($t['note_ok']) . '</p>';
    envoyer_mail($email, $t['sujet_ok'], mail_cadre($l, $html), $t['texte_ok'] . "\n" . $lien . "\n\n" . $t['note_ok'] . "\n\n" . pied_texte($l));
}


function mail_alerte_prix(string $email, string $langue, string $jeton, float $prix): void
{
    $l = langue_mail($langue);
    $t = MAIL_ALERTE[$l];
    $p = prix_texte($prix, $l);
    $stop = lien_page($l) . '?alerte=stop&j=' . $jeton . '#alerte';
    $direct = adresse_site() . '/api/site/alerte/desinscrire?j=' . $jeton;
    $html = '<p style="margin:0 0 10px;font-size:18px"><b>' . echapper(remplir($t['sujet'], ['prix' => $p])) . '</b></p>'
        . '<p style="margin:0 0 10px">' . echapper(remplir($t['texte'], ['prix' => $p])) . '</p>'
        . '<p style="margin:0">' . echapper($t['texte2']) . '</p>'
        . bouton_mail($t['bouton'], lien_page($l, 'espace-client.html#envoi'));
    $bas = echapper($t['pourquoi']) . ' <a href="' . echapper($stop) . '" style="color:#0e3c8a">' . echapper($t['stop']) . '</a>';
    $texte = remplir($t['texte'], ['prix' => $p]) . "\n\n" . $t['texte2'] . "\n\n" . $t['bouton'] . deux_points($l) . lien_page($l, 'espace-client.html#envoi')
        . "\n\n" . pied_texte($l) . "\n\n" . $t['pourquoi'] . "\n" . $t['stop'] . deux_points($l) . $stop;
    envoyer_mail($email, remplir($t['sujet'], ['prix' => $p]), mail_cadre($l, $html, $bas), $texte, [],
        ['List-Unsubscribe' => '<' . $direct . '>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
}


function mail_resume_mois(string $a, string $sujet, array $lignes, string $lien): void
{
    $html = '<p style="margin:0 0 12px;font-size:18px"><b>' . echapper($sujet) . '</b></p><ul style="margin:0;padding-left:20px;color:#344054">'
        . implode('', array_map(fn ($l) => '<li style="margin:0 0 6px">' . echapper($l) . '</li>', $lignes)) . '</ul>'
        . bouton_mail('Ouvrir ma page du site', $lien);
    envoyer_mail($a, $sujet, mail_cadre('fr', $html), $sujet . "\n\n- " . implode("\n- ", $lignes) . "\n\n" . $lien);
}








const MAIL_LIEN = [
    'fr' => ['Me connecter', 'ou tapez ce code sur le site :', "Le bouton et le code sont valables 10\u{a0}minutes, une seule fois. Le bouton marche sur le téléphone ou l'ordinateur où vous avez demandé le code. Ailleurs (autre appareil, ou bouton ouvert dans une autre appli), tapez ce code dans «\u{a0}Mon compte\u{a0}», sans en demander un nouveau\u{a0}: un nouveau code remplacerait celui-ci. Si vous n'avez rien demandé, ignorez ce message."],
    'de' => ['Anmelden', 'oder geben Sie diesen Code auf der Website ein:', "Schaltfläche und Code sind 10\u{a0}Minuten lang einmal gültig. Die Schaltfläche funktioniert auf dem Telefon oder Computer, auf dem Sie den Code angefordert haben. Anderswo (anderes Gerät oder Schaltfläche in einer anderen App geöffnet) geben Sie diesen Code unter „Mein Konto“ ein, ohne einen neuen anzufordern: Ein neuer Code würde diesen ersetzen. Wenn Sie nichts angefordert haben, ignorieren Sie diese Nachricht."],
    'en' => ['Sign me in', 'or type this code on the website:', "The button and the code work once, for 10\u{a0}minutes. The button works on the phone or computer where you asked for the code. Anywhere else (another device, or the button opened in another app), type this code in “My account” without asking for a new one: a new code would replace this one. If you did not ask for it, please ignore this message."],
    'it' => ['Accedi', 'oppure digitate questo codice sul sito:', "Il pulsante e il codice valgono una sola volta, per 10\u{a0}minuti. Il pulsante funziona sul telefono o sul computer da cui avete chiesto il codice. Altrove (un altro dispositivo, o il pulsante aperto in un'altra app), digitate questo codice in «Il mio account» senza chiederne uno nuovo: un nuovo codice sostituirebbe questo. Se non avete richiesto nulla, ignorate questo messaggio."],
    'es' => ['Iniciar sesión', 'o escriba este código en el sitio:', "El botón y el código son válidos una sola vez, durante 10\u{a0}minutos. El botón funciona en el teléfono o el ordenador donde pidió el código. En otro lugar (otro dispositivo, o el botón abierto en otra aplicación), escriba este código en «Mi cuenta» sin pedir uno nuevo: un código nuevo sustituiría a este. Si no ha solicitado nada, ignore este mensaje."],
];

const MAIL_ETAPE = [
    'fr' => [
        'bonjour' => 'Bonjour {prenom},',
        'traite' => ['Votre étiquette prépayée est partie ({ref})', "Votre étiquette de transport prépayée vous a été envoyée par e-mail. Collez-la sur le colis, glissez le bordereau dedans et déposez-le au plus tard le {date} pour garder votre prix de {prix} €/kg."],
        'recu' => ['Votre colis est bien arrivé ({ref})', "Votre colis est bien arrivé. Nous le pesons devant la caméra : le colis fermé (poids brut), puis le carbure seul (poids net). Nous vous envoyons ensuite le poids et le montant."],
        'pese' => ['Votre carbure est pesé : {net} kg ({ref})', 'Poids net, le carbure seul : {net} kg{brut}. Au prix garanti de {prix} €/kg, cela fait {montant} €. Si vous êtes d\'accord, répondez simplement « OK » à cet e-mail : votre paiement part sous 48 h (jours ouvrés). La pesée a été filmée : la vidéo est à votre disposition sur simple demande.'],
        'pese_bon' => "Poids net, le carbure seul : {net} kg{brut}. Votre bon d'achat est de {montant} €. Si vous êtes d'accord, répondez simplement « OK » à cet e-mail : votre paiement part sous 48 h (jours ouvrés). La pesée a été filmée : la vidéo est à votre disposition sur simple demande.",
        'brut' => ' (colis fermé : {brut} kg)',
        'paye' => ['Votre paiement de {montant} € est parti ({ref})', 'Votre paiement de {montant} € est parti par {paiement}. Merci pour votre confiance !'],
        'virement' => 'virement', 'cheque' => 'chèque', 'bouton' => 'Voir ma demande',

        'avis' => ['Donner mon avis', "Une fois votre paiement reçu, dites-nous en deux appuis comment s'est passée votre vente."],
        'etapes' => ['Demande', 'Étiquette', 'Dépôt', 'Pesée', 'Paiement'], 'etape_vendeur' => 'Transport',
        'wa' => [
            'traite' => 'Bonjour {prenom}, ici Ain Recycling : votre étiquette prépayée pour la demande {ref} vous a été envoyée par e-mail. À déposer au plus tard le {date}.',
            'recu' => 'Bonjour {prenom}, ici Ain Recycling : votre colis {ref} est bien arrivé. Nous le pesons et nous vous envoyons le poids.',
            'pese' => 'Bonjour {prenom}, ici Ain Recycling : votre carbure est pesé, {net} kg net, soit {montant} € au prix garanti. Êtes-vous d\'accord ? Répondez OK et le paiement part sous 48 h (jours ouvrés). La pesée est filmée : je vous envoie la vidéo si vous le souhaitez.',
            'pese_bon' => "Bonjour {prenom}, ici Ain Recycling : votre carbure est pesé, {net} kg net. Votre bon d'achat est de {montant} €. Êtes-vous d'accord ? Répondez OK et le paiement part sous 48 h (jours ouvrés). La pesée est filmée : je vous envoie la vidéo si vous le souhaitez.",
            'paye' => 'Bonjour {prenom}, ici Ain Recycling : votre paiement de {montant} € est parti par {paiement}. Merci !',
        ],
    ],
    'de' => [
        'bonjour' => 'Guten Tag {prenom},',
        'traite' => ['Ihr vorausbezahltes Etikett ist unterwegs ({ref})', 'Ihr vorausbezahltes Versandetikett wurde Ihnen per E-Mail geschickt. Kleben Sie es auf das Paket, legen Sie den Versandschein hinein und geben Sie es spätestens am {date} ab, damit Ihr Preis von {prix} €/kg gilt.'],
        'recu' => ['Ihr Paket ist angekommen ({ref})', 'Ihr Paket ist gut angekommen. Wir wiegen es vor der Kamera: zuerst das geschlossene Paket (Bruttogewicht), dann das Hartmetall allein (Nettogewicht). Anschließend teilen wir Ihnen Gewicht und Betrag mit.'],
        'pese' => ['Ihr Hartmetall ist gewogen: {net} kg ({ref})', 'Nettogewicht, das Hartmetall allein: {net} kg{brut}. Zum garantierten Preis von {prix} €/kg sind das {montant} €. Wenn Sie einverstanden sind, antworten Sie einfach mit „OK“ auf diese E-Mail: Ihre Zahlung erfolgt innerhalb von 48 Std. (Werktage). Das Wiegen wurde gefilmt: Das Video senden wir Ihnen auf Wunsch gern zu.'],
        'pese_bon' => 'Nettogewicht, das Hartmetall allein: {net} kg{brut}. Ihr Ankaufbeleg beträgt {montant} €. Wenn Sie einverstanden sind, antworten Sie einfach mit „OK“ auf diese E-Mail: Ihre Zahlung erfolgt innerhalb von 48 Std. (Werktage). Das Wiegen wurde gefilmt: Das Video senden wir Ihnen auf Wunsch gern zu.',
        'brut' => ' (geschlossenes Paket: {brut} kg)',
        'paye' => ['Ihre Zahlung von {montant} € ist unterwegs ({ref})', 'Ihre Zahlung von {montant} € wurde per {paiement} veranlasst. Vielen Dank für Ihr Vertrauen!'],
        'virement' => 'Überweisung', 'cheque' => 'Scheck', 'bouton' => 'Meine Anfrage ansehen',

        'avis' => ['Meine Bewertung abgeben', 'Sobald Ihre Zahlung eingegangen ist: Sagen Sie uns mit zwei Klicks, wie Ihr Verkauf gelaufen ist.'],
        'etapes' => ['Anfrage', 'Etikett', 'Abgabe', 'Wiegung', 'Zahlung'], 'etape_vendeur' => 'Transport',
        'wa' => [
            'traite' => 'Guten Tag {prenom}, hier Ain Recycling: Ihr vorausbezahltes Etikett für die Anfrage {ref} wurde Ihnen per E-Mail geschickt. Bitte spätestens am {date} abgeben.',
            'recu' => 'Guten Tag {prenom}, hier Ain Recycling: Ihr Paket {ref} ist gut angekommen. Wir wiegen es und teilen Ihnen das Gewicht mit.',
            'pese' => 'Guten Tag {prenom}, hier Ain Recycling: Ihr Hartmetall ist gewogen, {net} kg netto, also {montant} € zum garantierten Preis. Sind Sie einverstanden? Antworten Sie mit OK, dann erfolgt die Zahlung innerhalb von 48 Std. (Werktage). Das Wiegen wurde gefilmt: Auf Wunsch sende ich Ihnen das Video.',
            'pese_bon' => 'Guten Tag {prenom}, hier Ain Recycling: Ihr Hartmetall ist gewogen, {net} kg netto. Ihr Ankaufbeleg beträgt {montant} €. Sind Sie einverstanden? Antworten Sie mit OK, dann erfolgt die Zahlung innerhalb von 48 Std. (Werktage). Das Wiegen wurde gefilmt: Auf Wunsch sende ich Ihnen das Video.',
            'paye' => 'Guten Tag {prenom}, hier Ain Recycling: Ihre Zahlung von {montant} € wurde per {paiement} veranlasst. Danke!',
        ],
    ],
    'en' => [
        'bonjour' => 'Hello {prenom},',
        'traite' => ['Your prepaid label is on its way ({ref})', 'Your prepaid shipping label has been emailed to you. Stick it on the parcel, put the shipping slip inside and drop it off by {date} at the latest to keep your price of {prix} €/kg.'],
        'recu' => ['Your parcel has arrived ({ref})', 'Your parcel has arrived safely. We weigh it on camera: first the closed parcel (gross weight), then the carbide on its own (net weight). We will then send you the weight and the amount.'],
        'pese' => ['Your carbide has been weighed: {net} kg ({ref})', 'Net weight, the carbide on its own: {net} kg{brut}. At the guaranteed price of {prix} €/kg, that comes to {montant} €. If you agree, simply reply “OK” to this email: your payment will be sent within 48 h (working days). The weighing was filmed: we will send you the video on request.'],
        'pese_bon' => 'Net weight, the carbide on its own: {net} kg{brut}. Your purchase receipt comes to {montant} €. If you agree, simply reply “OK” to this email: your payment will be sent within 48 h (working days). The weighing was filmed: we will send you the video on request.',
        'brut' => ' (closed parcel: {brut} kg)',
        'paye' => ['Your payment of {montant} € has been sent ({ref})', 'Your payment of {montant} € has been sent by {paiement}. Thank you for your trust!'],
        'virement' => 'bank transfer', 'cheque' => 'cheque', 'bouton' => 'View my request',

        'avis' => ['Give my feedback', 'Once your payment has arrived, tell us in two taps how your sale went.'],
        'etapes' => ['Request', 'Label', 'Drop-off', 'Weighing', 'Payment'], 'etape_vendeur' => 'Shipping',
        'wa' => [
            'traite' => 'Hello {prenom}, this is Ain Recycling: your prepaid label for request {ref} has been emailed to you. Please drop the parcel off by {date}.',
            'recu' => 'Hello {prenom}, this is Ain Recycling: your parcel {ref} has arrived safely. We are weighing it and will send you the weight.',
            'pese' => 'Hello {prenom}, this is Ain Recycling: your carbide has been weighed, {net} kg net, i.e. {montant} € at the guaranteed price. Do you agree? Reply OK and the payment will be sent within 48 h (working days). The weighing was filmed: I can send you the video if you wish.',
            'pese_bon' => 'Hello {prenom}, this is Ain Recycling: your carbide has been weighed, {net} kg net. Your purchase receipt comes to {montant} €. Do you agree? Reply OK and the payment will be sent within 48 h (working days). The weighing was filmed: I can send you the video if you wish.',
            'paye' => 'Hello {prenom}, this is Ain Recycling: your payment of {montant} € has been sent by {paiement}. Thank you!',
        ],
    ],
    'it' => [
        'bonjour' => 'Buongiorno {prenom},',
        'traite' => ['La vostra etichetta prepagata è partita ({ref})', 'La vostra etichetta di trasporto prepagata vi è stata inviata per e-mail. Incollatela sul pacco, inserite la distinta e consegnatelo entro il {date} per mantenere il prezzo di {prix} €/kg.'],
        'recu' => ['Il vostro pacco è arrivato ({ref})', "Il vostro pacco è arrivato. Lo pesiamo davanti alla telecamera: prima il pacco chiuso (peso lordo), poi il metallo duro da solo (peso netto). Poi vi comunichiamo il peso e l'importo."],
        'pese' => ['Il vostro metallo duro è pesato: {net} kg ({ref})', 'Peso netto, il metallo duro da solo: {net} kg{brut}. Al prezzo garantito di {prix} €/kg, fanno {montant} €. Se siete d\'accordo, rispondete semplicemente «OK» a questa e-mail: il pagamento parte entro 48 h (giorni lavorativi). La pesatura è stata filmata: il video è a vostra disposizione su semplice richiesta.'],
        'pese_bon' => "Peso netto, il metallo duro da solo: {net} kg{brut}. Il vostro buono d'acquisto è di {montant} €. Se siete d'accordo, rispondete semplicemente «OK» a questa e-mail: il pagamento parte entro 48 h (giorni lavorativi). La pesatura è stata filmata: il video è a vostra disposizione su semplice richiesta.",
        'brut' => ' (pacco chiuso: {brut} kg)',
        'paye' => ['Il vostro pagamento di {montant} € è partito ({ref})', 'Il vostro pagamento di {montant} € è partito tramite {paiement}. Grazie per la fiducia!'],
        'virement' => 'bonifico', 'cheque' => 'assegno', 'bouton' => 'Vedere la mia richiesta',

        'avis' => ['Lasciare il mio parere', "Appena ricevuto il pagamento, diteci in due clic com'è andata la vendita."],
        'etapes' => ['Richiesta', 'Etichetta', 'Consegna', 'Pesatura', 'Pagamento'], 'etape_vendeur' => 'Trasporto',
        'wa' => [
            'traite' => "Buongiorno {prenom}, qui Ain Recycling: l'etichetta prepagata per la richiesta {ref} vi è stata inviata per e-mail. Da consegnare entro il {date}.",
            'recu' => 'Buongiorno {prenom}, qui Ain Recycling: il vostro pacco {ref} è arrivato. Lo pesiamo e vi comunichiamo il peso.',
            'pese' => 'Buongiorno {prenom}, qui Ain Recycling: il vostro metallo duro è pesato, {net} kg netti, cioè {montant} € al prezzo garantito. Siete d\'accordo? Rispondete OK e il pagamento parte entro 48 h (giorni lavorativi). La pesatura è stata filmata: se volete vi mando il video.',
            'pese_bon' => "Buongiorno {prenom}, qui Ain Recycling: il vostro metallo duro è pesato, {net} kg netti. Il vostro buono d'acquisto è di {montant} €. Siete d'accordo? Rispondete OK e il pagamento parte entro 48 h (giorni lavorativi). La pesatura è stata filmata: se volete vi mando il video.",
            'paye' => 'Buongiorno {prenom}, qui Ain Recycling: il vostro pagamento di {montant} € è partito tramite {paiement}. Grazie!',
        ],
    ],
    'es' => [
        'bonjour' => 'Hola {prenom}:',
        'traite' => ['Su etiqueta prepagada ya está enviada ({ref})', 'Le hemos enviado por correo electrónico su etiqueta de transporte prepagada. Péguela en el paquete, meta la hoja de envío dentro y entréguelo a más tardar el {date} para conservar su precio de {prix} €/kg.'],
        'recu' => ['Su paquete ha llegado ({ref})', 'Su paquete ha llegado bien. Lo pesamos delante de la cámara: primero el paquete cerrado (peso bruto) y luego el metal duro solo (peso neto). Después le comunicamos el peso y el importe.'],
        'pese' => ['Su metal duro está pesado: {net} kg ({ref})', 'Peso neto, el metal duro solo: {net} kg{brut}. Al precio garantizado de {prix} €/kg, son {montant} €. Si está de acuerdo, responda simplemente «OK» a este correo: su pago sale en 48 h (días laborables). El pesaje se ha grabado: le enviamos el vídeo si lo solicita.'],
        'pese_bon' => 'Peso neto, el metal duro solo: {net} kg{brut}. Su justificante de compra es de {montant} €. Si está de acuerdo, responda simplemente «OK» a este correo: su pago sale en 48 h (días laborables). El pesaje se ha grabado: le enviamos el vídeo si lo solicita.',
        'brut' => ' (paquete cerrado: {brut} kg)',
        'paye' => ['Su pago de {montant} € ya está enviado ({ref})', 'Su pago de {montant} € se ha enviado por {paiement}. ¡Gracias por su confianza!'],
        'virement' => 'transferencia', 'cheque' => 'cheque', 'bouton' => 'Ver mi solicitud',

        'avis' => ['Dar mi opinión', 'Cuando reciba el pago, díganos en dos clics cómo ha ido su venta.'],
        'etapes' => ['Solicitud', 'Etiqueta', 'Entrega', 'Pesaje', 'Pago'], 'etape_vendeur' => 'Transporte',
        'wa' => [
            'traite' => 'Hola {prenom}, le escribe Ain Recycling: le hemos enviado por correo electrónico la etiqueta prepagada de la solicitud {ref}. Entréguela a más tardar el {date}.',
            'recu' => 'Hola {prenom}, le escribe Ain Recycling: su paquete {ref} ha llegado bien. Lo pesamos y le comunicamos el peso.',
            'pese' => 'Hola {prenom}, le escribe Ain Recycling: su metal duro está pesado, {net} kg netos, es decir {montant} € al precio garantizado. ¿Está de acuerdo? Responda OK y el pago sale en 48 h (días laborables). El pesaje se ha grabado: si lo desea, le envío el vídeo.',
            'pese_bon' => 'Hola {prenom}, le escribe Ain Recycling: su metal duro está pesado, {net} kg netos. Su justificante de compra es de {montant} €. ¿Está de acuerdo? Responda OK y el pago sale en 48 h (días laborables). El pesaje se ha grabado: si lo desea, le envío el vídeo.',
            'paye' => 'Hola {prenom}, le escribe Ain Recycling: su pago de {montant} € se ha enviado por {paiement}. ¡Gracias!',
        ],
    ],
];


function valeurs_etape(array $c, array $e, string $langue): array
{
    $m = MAIL_ETAPE[$langue] ?? MAIL_ETAPE['fr'];
    $montant = $e['montant'] ?? null;

    if (!$montant && !empty($e['poids_net']) && !empty($e['prix_kg'])) $montant = montant_pesee((float) $e['poids_net'], (float) $e['prix_kg']);
    return [
        'prenom' => $c['prenom'], 'ref' => $e['reference'],
        'date' => !empty($e['garanti_jusqu']) ? date_longue((string) $e['garanti_jusqu'], $langue) : '',
        'prix' => !empty($e['prix_kg']) ? prix_texte((float) $e['prix_kg'], $langue) : '',

        'net' => !empty($e['poids_net']) ? kg_texte((float) $e['poids_net'], $langue, 2) : '',
        'brut' => !empty($e['poids_brut']) ? remplir($m['brut'], ['brut' => kg_texte((float) $e['poids_brut'], $langue, 2)]) : '',
        'montant' => $montant ? montant_texte((float) $montant, $langue) : '',
        'paiement' => paiement_fait($e) === 'Chèque' ? $m['cheque'] : $m['virement'],
    ];
}


function paiement_fait(array $e): string
{
    $d = mb_strtolower(trim((string) ($e['paye_detail'] ?? '')));
    if (str_starts_with($d, 'chèque') || str_starts_with($d, 'cheque')) return 'Chèque';
    if (str_starts_with($d, 'virement')) return 'Virement';
    return (string) $e['paiement'];
}



function pese_autre_montant(array $e): bool
{
    if (empty($e['montant']) || empty($e['poids_net'])) return false;

    return empty($e['prix_kg']) || centimes((float) $e['montant']) !== montant_centimes((float) $e['poids_net'], (float) $e['prix_kg']);
}



function suivi_mail(int $faites, string $langue, bool $vendeur = false): string
{
    $m = MAIL_ETAPE[$langue] ?? MAIL_ETAPE['fr'];
    $noms = $m['etapes'];
    if ($vendeur) $noms[1] = $m['etape_vendeur'];
    $barres = $textes = '';
    foreach ($noms as $i => $nom) {
        $fait = $i < $faites;
        $barres .= '<td style="padding:0 2px"><div style="height:6px;border-radius:6px;background:' . ($fait ? '#187a4e' : '#e0e7e3') . '"></div></td>';
        $textes .= '<td style="padding:6px 2px 0;font-size:11px;text-align:center;color:' . ($i === $faites - 1 ? '#0e3c8a;font-weight:bold' : '#5b6763') . '">' . echapper($nom) . '</td>';
    }
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0 6px;table-layout:fixed"><tr>' . $barres . '</tr><tr>' . $textes . '</tr></table>';
}


function mail_etape(array $c, array $e, string $etape): void
{
    $langue = langue_mail($c['langue']);
    $m = MAIL_ETAPE[$langue] ?? MAIL_ETAPE['fr'];
    if (!isset($m[$etape])) return;
    if ($etape === 'pese' && empty($e['poids_net'])) return;
    $v = valeurs_etape($c, $e, $langue);
    [$sujet, $texte] = [remplir($m[$etape][0], $v), remplir($etape === 'pese' && pese_autre_montant($e) ? $m['pese_bon'] : $m[$etape][1], $v)];
    $faites = ['traite' => 2, 'recu' => 3, 'pese' => 4, 'paye' => 5][$etape];
    $lien = lien_page($langue, 'espace-client.html') . '#demandes';
    $html = '<p style="margin:0 0 10px">' . echapper(remplir($m['bonjour'], $v)) . '</p>'
        . '<p style="margin:0 0 4px">' . echapper($texte) . '</p>' . suivi_mail($faites, $langue, ($e['transport'] ?? '') === 'vendeur') . bouton_mail($m['bouton'], $lien);
    $suite = '';

    if ($etape === 'paye' && isset($m['avis'])) {
        $lien_avis = lien_avis($langue, (string) $e['reference']);
        $html .= '<p style="margin:16px 0 0;font-size:15px;color:#475467">' . echapper($m['avis'][1]) . ' <a href="' . echapper($lien_avis)
            . '" style="color:#0e3c8a;font-weight:bold">' . echapper($m['avis'][0]) . '</a></p>';
        $suite = "\n\n" . $m['avis'][1] . ' ' . $m['avis'][0] . deux_points($langue) . $lien_avis;
    }
    envoyer_mail($c['email'], $sujet, mail_cadre($langue, $html), remplir($m['bonjour'], $v) . "\n\n" . $texte . "\n\n" . $m['bouton'] . deux_points($langue) . $lien . $suite . "\n\n" . pied_texte($langue), [], [], [], $e['id'] ?? null);
}


function mail_suivi(array $c, array $e): void
{
    $a = (string) reglage('mail_admin', '');
    if ($a === '' || empty($e['suivis'])) return;
    $personne = trim($c['prenom'] . ' ' . majuscules($c['nom']));
    $lignes = [$personne . ' a expédié son colis à ses frais (' . $e['reference'] . ', ' . count($e['colis']) . ' colis, ' . kg_texte((float) $e['total']) . ' kg environ).',
        'Numéro' . (count($e['suivis']) > 1 ? 's' : '') . ' de suivi : ' . implode(' · ', $e['suivis'])];
    $lien = adresse_site() . '/gestion/#' . $e['reference'];
    $html = implode('', array_map(fn ($x) => '<p style="margin:0 0 10px">' . echapper($x) . '</p>', $lignes)) . bouton_mail('Voir la demande', $lien);
    envoyer_mail($a, '🚚 Colis expédié : ' . $personne . ' (' . $e['reference'] . ')', mail_cadre('fr', $html), implode("\n\n", [...$lignes, "Voir la demande : $lien"]));
}


const MAIL_ETIQUETTE = [
    'fr' => ['sujet' => 'Votre étiquette prépayée ({ref})', 'fichier' => 'etiquette',
        'texte' => 'Voici votre étiquette de transport prépayée, en pièce jointe. Imprimez-la sur une feuille A4, collez-la bien à plat sur le colis et déposez-le {depot} au plus tard le {date}, pour garder votre prix de {prix} €/kg.',
        'plusieurs' => 'Vous envoyez {n} colis : collez une étiquette sur chaque colis.',
        'compte' => 'Elle est aussi dans votre compte, si vous la perdez.',
        'imprimante' => 'Pas d\'imprimante ? Une médiathèque, un point copie ou un proche peut l\'imprimer pour vous.'],
    'de' => ['sujet' => 'Ihr vorausbezahltes Versandetikett ({ref})', 'fichier' => 'etikett',
        'texte' => 'Anbei finden Sie Ihr vorausbezahltes Versandetikett. Drucken Sie es auf ein A4-Blatt, kleben Sie es glatt auf das Paket und geben Sie das Paket spätestens am {date} {depot} ab, damit Ihr Preis von {prix} €/kg gilt.',
        'plusieurs' => 'Sie senden {n} Pakete: Kleben Sie auf jedes Paket ein Etikett.',
        'compte' => 'Sie finden es auch in Ihrem Konto, falls Sie es verlieren.',
        'imprimante' => 'Kein Drucker? Eine Bibliothek, ein Copyshop oder ein Bekannter kann es für Sie ausdrucken.'],
    'en' => ['sujet' => 'Your prepaid shipping label ({ref})', 'fichier' => 'label',
        'texte' => 'Here is your prepaid shipping label, attached. Print it on A4 paper, stick it flat on the parcel and drop the parcel off {depot} by {date} at the latest to keep your price of {prix} €/kg.',
        'plusieurs' => 'You are sending {n} parcels: stick one label on each parcel.',
        'compte' => 'It is also in your account, in case you lose it.',
        'imprimante' => 'No printer? A library, a print shop or a friend can print it for you.'],
    'it' => ['sujet' => 'La vostra etichetta prepagata ({ref})', 'fichier' => 'etichetta',
        'texte' => 'In allegato trovate la vostra etichetta di spedizione prepagata. Stampatela su un foglio A4, incollatela ben distesa sul pacco e consegnate il pacco {depot} entro il {date}, per mantenere il prezzo di {prix} €/kg.',
        'plusieurs' => 'Spedite {n} pacchi: incollate un\'etichetta su ogni pacco.',
        'compte' => 'La trovate anche nel vostro account, se doveste perderla.',
        'imprimante' => 'Niente stampante? Una biblioteca, una copisteria o un conoscente può stamparla per voi.'],
    'es' => ['sujet' => 'Su etiqueta prepagada ({ref})', 'fichier' => 'etiqueta',
        'texte' => 'Le enviamos adjunta su etiqueta de envío prepagada. Imprímala en una hoja A4, péguela bien plana en el paquete y entregue el paquete {depot} a más tardar el {date} para conservar su precio de {prix} €/kg.',
        'plusieurs' => 'Envía {n} paquetes: pegue una etiqueta en cada paquete.',
        'compte' => 'También está en su cuenta, por si la pierde.',
        'imprimante' => '¿No tiene impresora? Una biblioteca, una copistería o un conocido puede imprimirla por usted.'],
];


const MAIL_DEPOTS = [
    'fr' => ['POFR' => 'dans un bureau de poste ou un relais Colissimo', 'MONR' => 'dans un point relais Mondial Relay', 'CHRP' => 'dans un relais Pickup (Chronopost)', 'UPSE' => 'dans un point UPS Access Point', 'SOGP' => 'dans un relais Relais Colis', 'COPR' => 'dans un relais Colis Privé', '' => 'au point de dépôt indiqué sur l\'étiquette'],
    'de' => ['POFR' => 'in einer Postfiliale oder einem Colissimo-Paketshop', 'MONR' => 'in einem Mondial-Relay-Paketshop', 'CHRP' => 'in einem Pickup-Paketshop (Chronopost)', 'UPSE' => 'in einem UPS Access Point', 'SOGP' => 'in einem Relais-Colis-Paketshop', 'COPR' => 'in einem Colis-Privé-Paketshop', '' => 'an der auf dem Etikett angegebenen Abgabestelle'],
    'en' => ['POFR' => 'at a post office or a Colissimo relay point', 'MONR' => 'at a Mondial Relay point', 'CHRP' => 'at a Chronopost Pickup point', 'UPSE' => 'at a UPS Access Point', 'SOGP' => 'at a Relais Colis point', 'COPR' => 'at a Colis Privé point', '' => 'at the drop-off point shown on the label'],
    'it' => ['POFR' => 'in un ufficio postale o in un punto di ritiro Colissimo', 'MONR' => 'in un punto Mondial Relay', 'CHRP' => 'in un punto Pickup Chronopost', 'UPSE' => 'in un UPS Access Point', 'SOGP' => 'in un punto Relais Colis', 'COPR' => 'in un punto Colis Privé', '' => 'nel punto di consegna indicato sull\'etichetta'],
    'es' => ['POFR' => 'en una oficina de correos o un punto de recogida Colissimo', 'MONR' => 'en un punto Mondial Relay', 'CHRP' => 'en un punto Pickup de Chronopost', 'UPSE' => 'en un UPS Access Point', 'SOGP' => 'en un punto Relais Colis', 'COPR' => 'en un punto Colis Privé', '' => 'en el punto de entrega indicado en la etiqueta'],
];



function mail_etiquette(array $c, array $e, array $pdfs, string $operateur = 'POFR'): void
{
    $langue = langue_mail($c['langue']);
    $m = MAIL_ETIQUETTE[$langue] ?? MAIL_ETIQUETTE['fr'];
    $me = MAIL_ETAPE[$langue] ?? MAIL_ETAPE['fr'];
    $depots = MAIL_DEPOTS[$langue] ?? MAIL_DEPOTS['fr'];
    $v = valeurs_etape($c, $e, $langue) + ['n' => (string) count($e['colis']), 'depot' => $depots[$operateur] ?? $depots['']];
    $lignes = [remplir($m['texte'], $v)];
    if (count($e['colis']) > 1) $lignes[] = remplir($m['plusieurs'], $v);
    $lignes[] = $m['compte'];
    $lignes[] = $m['imprimante'];
    $lien = lien_page($langue, 'espace-client.html') . '#demandes';
    $html = '<p style="margin:0 0 10px">' . echapper(remplir($me['bonjour'], $v)) . '</p>'
        . implode('', array_map(fn ($x) => '<p style="margin:0 0 10px">' . echapper($x) . '</p>', $lignes))
        . suivi_mail(2, $langue) . bouton_mail($me['bouton'], $lien);
    $pieces = [];
    foreach (array_values($pdfs) as $i => $octets) {
        $pieces[] = ['filename' => $m['fichier'] . '-' . $e['reference'] . (count($pdfs) > 1 ? '-' . ($i + 1) : '') . '.pdf', 'content' => base64_encode($octets)];
    }
    envoyer_mail($c['email'], remplir($m['sujet'], $v), mail_cadre($langue, $html),
        remplir($me['bonjour'], $v) . "\n\n" . implode("\n\n", $lignes) . "\n\n" . $me['bouton'] . deux_points($langue) . $lien . "\n\n" . pied_texte($langue),
        [], [], $pieces, $e['id']);
}


function lien_avis(string $langue, string $reference): string
{
    return lien_page($langue, 'espace-client.html') . '#avis-' . rawurlencode($reference);
}

const AVIS_PLUS_FR = ['paiement' => 'paiement rapide', 'prix' => 'prix clair', 'pesee' => 'pesée transparente', 'reponse' => 'réponse rapide', 'simple' => 'envoi simple', 'contact' => 'échange agréable'];



function mail_avis(array $c, array $e): void
{
    $a = (string) reglage('mail_admin', '');
    $avis = $e['avis'] ?? null;
    if ($a === '' || !$avis) return;
    $personne = trim($c['prenom'] . ' ' . majuscules($c['nom']));
    $etoiles = str_repeat('★', (int) $avis['note']) . str_repeat('☆', 5 - (int) $avis['note']);
    $lignes = [$personne . ($c['ville'] !== '' ? ' (' . $c['ville'] . ')' : '') . ' a donné son avis sur sa vente ' . $e['reference'] . " : $etoiles (" . $avis['note'] . ' sur 5).'];
    if ($avis['plus']) $lignes[] = 'Ce qui lui a plu : ' . implode(', ', array_map(fn ($k) => AVIS_PLUS_FR[$k] ?? $k, $avis['plus'])) . '.';
    if ($avis['texte'] !== '') $lignes[] = 'Son mot : « ' . $avis['texte'] . ' »';
    $lignes[] = $avis['public'] ? "Accord donné pour l'afficher sur le site, signé de ses initiales seulement (« " . initiales_de((string) $c['prenom'], (string) $c['nom'])
        . " » : jamais son nom ni sa société). Rien ne s'affiche tout seul : ouvre la vente et appuie sur « Afficher sur le site »."
        : "Pas d'accord pour l'afficher : cet avis est pour toi seul.";
    $lien = adresse_site() . '/gestion/#' . $e['reference'];
    $html = implode('', array_map(fn ($l) => '<p style="margin:0 0 10px">' . echapper($l) . '</p>', $lignes)) . bouton_mail('Voir la vente', $lien);
    envoyer_mail($a, '⭐ Avis ' . $avis['note'] . '/5 : ' . $personne . ' (' . $e['reference'] . ')', mail_cadre('fr', $html), implode("\n\n", [...$lignes, "Voir la vente : $lien"]));
}




function mail_avis_lien(array $l, ?array $c): void
{
    $a = (string) reglage('mail_admin', '');
    $avis = $l['avis'] ?? null;
    if ($a === '' || !$avis) return;
    $personne = $c ? trim($c['prenom'] . ' ' . majuscules($c['nom'])) : trim($l['prenom'] . ' (' . $l['initiales'] . ')');
    $etoiles = str_repeat('★', (int) $avis['note']) . str_repeat('☆', 5 - (int) $avis['note']);
    $lignes = [$personne . ' a donné son avis' . ($l['bon'] !== '' ? ' sur sa vente du bon ' . $l['bon'] : '') . " : $etoiles (" . $avis['note'] . ' sur 5).'];
    if ($avis['plus']) $lignes[] = 'Ce qui lui a plu : ' . implode(', ', array_map(fn ($k) => AVIS_PLUS_FR[$k] ?? $k, $avis['plus'])) . '.';
    if ($avis['texte'] !== '') $lignes[] = 'Son mot : « ' . $avis['texte'] . ' »';
    $lignes[] = 'Accord donné pour l\'afficher sur le site, signé « ' . $l['initiales'] . ' » seulement. Rien ne s\'affiche tout seul : dans ta gestion, '
        . 'sur « Aujourd\'hui », appuie sur « Afficher sur le site » sous son avis.';
    $lien = adresse_site() . '/gestion/';
    $html = implode('', array_map(fn ($x) => '<p style="margin:0 0 10px">' . echapper($x) . '</p>', $lignes)) . bouton_mail('Ouvrir ma gestion', $lien);
    envoyer_mail($a, '⭐ Avis ' . $avis['note'] . '/5 : ' . $personne . ($l['bon'] !== '' ? ' (' . $l['bon'] . ')' : ''), mail_cadre('fr', $html),
        implode("\n\n", [...$lignes, "Ouvrir ma gestion : $lien"]));
}


function texte_whatsapp_etape(array $c, array $e, string $etape): string
{
    $langue = langue_mail($c['langue']);
    $m = MAIL_ETAPE[$langue] ?? MAIL_ETAPE['fr'];
    $cle = $etape === 'pese' && pese_autre_montant($e) ? 'pese_bon' : $etape;
    return remplir($m['wa'][$cle] ?? '', valeurs_etape($c, $e, $langue));
}



const MAIL_PIECE = [
    'fr' => ["Votre pièce d'identité expire bientôt", "Bonjour {prenom}, votre pièce d'identité ({type}) enregistrée sur votre compte Ain Recycling expire le {date}.", 'Pour vos prochaines ventes, remplacez-la en une minute depuis votre compte.', 'Mettre à jour ma pièce'],
    'de' => ['Ihr Ausweis läuft bald ab', 'Guten Tag {prenom}, das in Ihrem Ain-Recycling-Konto gespeicherte Dokument ({type}) läuft am {date} ab.', 'Für Ihre nächsten Verkäufe ersetzen Sie es in einer Minute in Ihrem Konto.', 'Ausweis aktualisieren'],
    'en' => ['Your ID document expires soon', 'Hello {prenom}, the ID document ({type}) saved in your Ain Recycling account expires on {date}.', 'For your next sales, replace it in one minute from your account.', 'Update my ID'],
    'it' => ["Il vostro documento d'identità scade presto", 'Buongiorno {prenom}, il documento ({type}) registrato nel vostro account Ain Recycling scade il {date}.', 'Per le prossime vendite, sostituitelo in un minuto dal vostro account.', 'Aggiornare il documento'],
    'es' => ['Su documento de identidad caduca pronto', 'Hola {prenom}: el documento ({type}) guardado en su cuenta de Ain Recycling caduca el {date}.', 'Para sus próximas ventas, sustitúyalo en un minuto desde su cuenta.', 'Actualizar mi documento'],
];

const TYPES_PIECE_LANGUES = [
    'de' => ["Carte d'identité" => 'Personalausweis', 'Passeport' => 'Reisepass', 'Titre de séjour' => 'Aufenthaltstitel', 'Permis de conduire' => 'Führerschein'],
    'en' => ["Carte d'identité" => 'Identity card', 'Passeport' => 'Passport', 'Titre de séjour' => 'Residence permit', 'Permis de conduire' => 'Driving licence'],
    'it' => ["Carte d'identité" => "Carta d'identità", 'Passeport' => 'Passaporto', 'Titre de séjour' => 'Permesso di soggiorno', 'Permis de conduire' => 'Patente di guida'],
    'es' => ["Carte d'identité" => 'Documento nacional de identidad', 'Passeport' => 'Pasaporte', 'Titre de séjour' => 'Permiso de residencia', 'Permis de conduire' => 'Permiso de conducir'],
];


function mail_piece_bientot(array $c): void
{
    if (!$c['piece'] || $c['piece']['expiration'] === '') return;
    $langue = langue_mail($c['langue']);
    $m = MAIL_PIECE[$langue] ?? MAIL_PIECE['fr'];
    $type = $langue === 'fr' ? mb_strtolower($c['piece']['type']) : (TYPES_PIECE_LANGUES[$langue][$c['piece']['type']] ?? $c['piece']['type']);
    $v = ['prenom' => $c['prenom'], 'type' => $type, 'date' => date_longue($c['piece']['expiration'], $langue)];
    $lien = lien_page($langue, 'espace-client.html') . '#profil';
    $html = '<p style="margin:0 0 10px">' . echapper(remplir($m[1], $v)) . '</p><p style="margin:0">' . echapper($m[2]) . '</p>' . bouton_mail($m[3], $lien);
    envoyer_mail($c['email'], $m[0], mail_cadre($langue, $html), remplir($m[1], $v) . "\n\n" . $m[2] . "\n\n" . $m[3] . deux_points($langue) . $lien . "\n\n" . pied_texte($langue));
}


function mail_bon_redemande(array $c, array $e): void
{
    $a = (string) reglage('mail_admin', '');
    if ($a === '') return;
    $nom = $c['prenom'] . ' ' . majuscules($c['nom']);
    $l1 = "$nom redemande son bon d'achat " . $e['bon_numero'] . ' (demande ' . $e['reference'] . ').';
    $l2 = 'Renvoie-le-lui par e-mail (' . $c['email'] . ')' . ($c['telephone'] !== '' ? ' ou par WhatsApp (' . $c['telephone'] . ')' : '') . '.';
    $html = '<p style="margin:0 0 10px">' . echapper($l1) . '</p><p style="margin:0">' . echapper($l2) . '</p>'
        . bouton_mail('Voir la demande', adresse_site() . '/gestion/#' . $e['reference']);
    envoyer_mail($a, '🧾 Bon redemandé : ' . $nom . ' (' . $e['bon_numero'] . ')', mail_cadre('fr', $html), $l1 . "\n\n" . $l2);
}


const MAIL_GARANTIE = [
    'fr' => ['Plus que 2 jours pour votre prix de {prix} €/kg ({ref})', "Votre colis n'est pas encore parti. Votre prix de {prix} €/kg est garanti jusqu'au {date}. Il suffit de déposer votre colis avec l'étiquette reçue par e-mail avant cette date.", 'Revoir ma demande'],
    'de' => ['Nur noch 2 Tage für Ihren Preis von {prix} €/kg ({ref})', 'Ihr Paket wurde noch nicht aufgegeben. Ihr Preis von {prix} €/kg ist bis zum {date} garantiert. Geben Sie Ihr Paket einfach bis dahin mit dem per E-Mail erhaltenen Etikett auf.', 'Meine Anfrage ansehen'],
    'en' => ['Only 2 days left for your price of {prix} €/kg ({ref})', 'Your parcel has not been sent yet. Your price of {prix} €/kg is guaranteed until {date}. Just drop off your parcel with the label we emailed you before that date.', 'See my request'],
    'it' => ['Solo 2 giorni per il vostro prezzo di {prix} €/kg ({ref})', 'Il vostro pacco non è ancora partito. Il vostro prezzo di {prix} €/kg è garantito fino al {date}. Basta consegnare il pacco con l\'etichetta ricevuta per e-mail entro quella data.', 'Rivedi la mia richiesta'],
    'es' => ['Solo 2 días para su precio de {prix} €/kg ({ref})', 'Su paquete aún no ha salido. Su precio de {prix} €/kg está garantizado hasta el {date}. Basta con entregar el paquete con la etiqueta recibida por correo antes de esa fecha.', 'Ver mi solicitud'],
];

function mail_rappel_garantie(array $c, array $e): void
{
    if (empty($e['prix_kg']) || empty($e['garanti_jusqu'])) return;
    $langue = langue_mail($c['langue']);
    $m = MAIL_GARANTIE[$langue] ?? MAIL_GARANTIE['fr'];
    $b = MAIL_ETAPE[$langue] ?? MAIL_ETAPE['fr'];
    $v = ['prenom' => $c['prenom'], 'ref' => $e['reference'], 'prix' => prix_texte((float) $e['prix_kg'], $langue), 'date' => date_longue((string) $e['garanti_jusqu'], $langue)];
    $lien = lien_page($langue, 'espace-client.html') . '#demandes';
    $html = '<p style="margin:0 0 10px">' . echapper(remplir($b['bonjour'], $v)) . '</p><p style="margin:0">' . echapper(remplir($m[1], $v)) . '</p>' . bouton_mail($m[2], $lien);
    envoyer_mail($c['email'], remplir($m[0], $v), mail_cadre($langue, $html), remplir($b['bonjour'], $v) . "\n\n" . remplir($m[1], $v) . "\n\n" . $m[2] . deux_points($langue) . $lien . "\n\n" . pied_texte($langue), [], [], [], $e['id'] ?? null);
}
