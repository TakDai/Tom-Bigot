<?php
/**
 * Agenda de Tom Bigot : jours libres ou pris, demandes de dates, page de gestion.
 *
 * Ce que le public reçoit : des dates et un état (« option » ou « pris »), rien d'autre.
 * Le nom des employeurs, les notes et les agendas reliés ne sortent que pour la gestion.
 *
 * Les données vivent HORS du dossier du site : une mise en ligne Git ne les efface pas
 * et aucune adresse ne permet de les lire.
 */
declare(strict_types=1);

const PROPRIETAIRE = 'contact@tom-bigot.fr';
const EXPEDITEUR = 'agenda@tom-bigot.fr';
const SITE = 'https://tom-bigot.fr';
const FUSEAU = 'Europe/Paris';
const HORIZON = 400;            // jours visibles à l'avance
const DUREE_LIEN = 1200;        // 20 minutes
const DUREE_SESSION = 15552000; // 180 jours
const COOKIE = '__Secure-agenda';

date_default_timezone_set(FUSEAU);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

/* ------------------------------------------------------------------ outils */

function repondre(array $corps, int $code = 200): void {
    http_response_code($code);
    echo json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function arreter(string $message, int $code = 400): void {
    repondre(['erreur' => $message], $code);
    exit;
}

function dossier(): string {
    $d = getenv('AGENDA_DONNEES') ?: dirname((string) realpath($_SERVER['DOCUMENT_ROOT'])) . '/.donnees-agenda';
    if (!is_dir($d) && !@mkdir($d, 0700, true) && !is_dir($d)) {
        arreter("L'agenda ne peut pas enregistrer ses données.", 500);
    }
    return $d;
}

function vide(): array {
    return [
        'secret' => bin2hex(random_bytes(32)), 'publie' => false, 'duree' => 3,
        'jours' => [], 'demandes' => [], 'agendas' => [], 'liens' => [], 'sessions' => [], 'compteurs' => [],
    ];
}

/** Lit les données ; avec $modifier, les réécrit sous verrou et rend la valeur de la fonction. */
function donnees(?callable $modifier = null) {
    $f = dossier() . '/agenda.json';
    $verrou = fopen(dossier() . '/verrou', 'c');
    if (!$verrou || !flock($verrou, $modifier ? LOCK_EX : LOCK_SH)) {
        arreter("L'agenda est occupé, réessayez dans un instant.", 503);
    }
    $brut = is_file($f) ? file_get_contents($f) : '';
    $d = $brut ? json_decode($brut, true) : vide();
    if (!is_array($d)) {
        arreter('Les données de l\'agenda sont illisibles.', 500);   // surtout ne pas repartir de zéro
    }
    $d += vide();
    $r = $d;
    if ($modifier) {
        $r = $modifier($d);
        $tmp = $f . '.' . bin2hex(random_bytes(4));
        $json = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $f)) {
            @unlink($tmp);
            arreter("L'agenda n'a pas pu enregistrer.", 500);
        }
        @chmod($f, 0600);
    }
    flock($verrou, LOCK_UN);
    return $r;
}

function ligne($v, int $max): string {
    $v = is_string($v) ? $v : '';
    $v = (string) preg_replace('/[\p{C}\s]+/u', ' ', $v);
    return trim(mb_substr($v, 0, $max));
}

function paragraphe($v, int $max): string {
    $v = is_string($v) ? str_replace("\r\n", "\n", $v) : '';
    $v = (string) preg_replace('/[^\P{C}\n]+/u', '', $v);
    return trim(mb_substr($v, 0, $max));
}

function estDate($v): bool {
    return is_string($v) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/** Dates valides, à venir, sans doublon, dans l'ordre. */
function dates($liste, int $max = 62): array {
    $bon = [];
    $debut = date('Y-m-d');
    $fin = date('Y-m-d', strtotime('+' . HORIZON . ' days'));
    foreach (is_array($liste) ? $liste : [] as $d) {
        if (estDate($d) && $d >= $debut && $d <= $fin) {
            $bon[$d] = true;
        }
    }
    ksort($bon);
    return array_slice(array_keys($bon), 0, $max);
}

/** « 12, 13 et 14 janvier 2027 » */
function enClair(array $dates): string {
    $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $groupes = [];
    foreach ($dates as $d) {
        [$a, $m, $j] = array_map('intval', explode('-', $d));
        $groupes["$a-$m"][] = $j === 1 ? '1er' : (string) $j;
    }
    $sorties = [];
    foreach ($groupes as $cle => $jours) {
        [$a, $m] = array_map('intval', explode('-', $cle));
        $dernier = array_pop($jours);
        $sorties[] = ($jours ? implode(', ', $jours) . ' et ' : '') . $dernier . ' ' . $mois[$m - 1] . ' ' . $a;
    }
    return implode(' ; ', $sorties);
}

function envoyer(string $a, string $sujet, string $texte, string $repondreA = PROPRIETAIRE, string $nom = 'Tom Bigot'): bool {
    foreach ([$a, $repondreA] as $adresse) {
        if (!filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
    }
    $code = static fn(string $s): string => '=?UTF-8?B?' . base64_encode($s) . '?=';
    $entetes = [
        'From: ' . $code($nom) . ' <' . EXPEDITEUR . '>',
        'Reply-To: ' . $repondreA,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'Auto-Submitted: auto-generated',
    ];
    return @mail($a, $code(ligne($sujet, 120)), chunk_split(base64_encode($texte)), implode("\r\n", $entetes));
}

/** Compte les passages : faux quand la limite est atteinte. */
function passage(array &$d, string $cle, int $max, int $fenetre): bool {
    $t = time();
    foreach ($d['compteurs'] as $k => $l) {
        $d['compteurs'][$k] = array_values(array_filter($l, static fn($x) => $x > $t - 86400));
        if (!$d['compteurs'][$k]) {
            unset($d['compteurs'][$k]);
        }
    }
    $recents = array_filter($d['compteurs'][$cle] ?? [], static fn($x) => $x > $t - $fenetre);
    if (count($recents) >= $max) {
        return false;
    }
    $d['compteurs'][$cle][] = $t;
    return true;
}

/** Empreinte du visiteur : jamais son adresse IP en clair dans les données. */
function visiteur(array $d): string {
    return substr(hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', $d['secret']), 0, 16);
}

/* ----------------------------------------------------- agendas reliés (iCal) */

function icalDate(string $valeur, array $params): ?array {
    $valeur = trim($valeur);
    try {
        if (preg_match('/^\d{8}$/', $valeur)) {
            return [new DateTimeImmutable($valeur . ' 00:00', new DateTimeZone(FUSEAU)), true];
        }
        if (!preg_match('/^(\d{8})T(\d{6})(Z?)$/', $valeur, $m)) {
            return null;
        }
        $zone = $m[3] ? 'UTC' : ($params['TZID'] ?? FUSEAU);
        try {
            $tz = new DateTimeZone(trim($zone, '"'));
        } catch (Exception $e) {
            $tz = new DateTimeZone(FUSEAU);
        }
        return [new DateTimeImmutable($m[1] . 'T' . $m[2], $tz), false];
    } catch (Exception $e) {
        return null;
    }
}

/** Dates de début de chaque répétition, jusqu'à $fin. Couvre ce que produisent Google, Apple et Outlook. */
function repetitions(DateTimeImmutable $debut, string $regle, DateTimeImmutable $fin): array {
    $r = [];
    foreach (explode(';', strtoupper($regle)) as $p) {
        [$k, $v] = array_pad(explode('=', $p, 2), 2, '');
        $r[$k] = $v;
    }
    $pas = max(1, (int) ($r['INTERVAL'] ?? 1));
    $nb = isset($r['COUNT']) ? (int) $r['COUNT'] : PHP_INT_MAX;
    if (!empty($r['UNTIL'])) {
        $u = icalDate($r['UNTIL'], []);
        if ($u) {
            $limite = $u[1] ? $u[0]->modify('+1 day -1 second') : $u[0];
            $fin = $limite < $fin ? $limite : $fin;
        }
    }
    $semaine = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];
    $parJour = array_filter(explode(',', $r['BYDAY'] ?? ''));
    $parMois = array_map('intval', array_filter(explode(',', $r['BYMONTH'] ?? '')));
    $heure = static fn(DateTimeImmutable $j): DateTimeImmutable => $j->setTime((int) $debut->format('H'), (int) $debut->format('i'), (int) $debut->format('s'));
    $sortie = [];
    $total = 0;

    for ($i = 0; $i < 4000; $i++) {
        $lot = [];
        switch ($r['FREQ'] ?? '') {
            case 'DAILY':
                $base = $debut->modify('+' . $i * $pas . ' days');
                if (!$parJour || in_array(array_search((int) $base->format('N'), $semaine, true), $parJour, true)) {
                    $lot[] = $base;
                }
                break;
            case 'WEEKLY':
                $lundi = $debut->modify('-' . ((int) $debut->format('N') - 1) . ' days');
                $base = $lundi->modify('+' . $i * $pas * 7 . ' days');
                foreach ($parJour ?: [array_search((int) $debut->format('N'), $semaine, true)] as $j) {
                    $lot[] = $base->modify('+' . (($semaine[substr($j, -2)] ?? 1) - 1) . ' days');
                }
                break;
            case 'MONTHLY':
            case 'YEARLY':
                $annuel = $r['FREQ'] === 'YEARLY';
                $base = $debut->setDate((int) $debut->format('Y'), (int) $debut->format('n'), 1)->modify('+' . $i * $pas . ($annuel ? ' years' : ' months'));
                $moisVises = $annuel && $parMois ? $parMois : [(int) $base->format('n')];
                foreach ($moisVises as $mv) {
                    $premier = $base->setDate((int) $base->format('Y'), $mv, 1);
                    $longueur = (int) $premier->format('t');
                    if ($parJour) {
                        $trouves = [];
                        foreach ($parJour as $j) {
                            $rang = (int) $j;
                            $memes = [];
                            for ($k = 1; $k <= $longueur; $k++) {
                                $c = $premier->setDate((int) $premier->format('Y'), $mv, $k);
                                if ((int) $c->format('N') === ($semaine[substr($j, -2)] ?? 0)) {
                                    $memes[] = $c;
                                }
                            }
                            foreach ($rang ? array_slice($memes, $rang > 0 ? $rang - 1 : $rang, 1) : $memes as $c) {
                                $trouves[] = $c;
                            }
                        }
                        sort($trouves);
                        if (!empty($r['BYSETPOS'])) {
                            $p = (int) $r['BYSETPOS'];
                            $trouves = array_slice($trouves, $p > 0 ? $p - 1 : $p, 1);
                        }
                        $lot = array_merge($lot, $trouves);
                    } else {
                        foreach (array_filter(explode(',', $r['BYMONTHDAY'] ?? '')) ?: [$debut->format('j')] as $n) {
                            $n = (int) $n < 0 ? $longueur + 1 + (int) $n : (int) $n;
                            if ($n >= 1 && $n <= $longueur) {
                                $lot[] = $premier->setDate((int) $premier->format('Y'), $mv, $n);
                            }
                        }
                    }
                }
                break;
            default:
                return [$debut];
        }
        sort($lot);
        foreach ($lot as $c) {
            $c = $heure($c);
            if ($c < $debut) {
                continue;
            }
            if ($c > $fin || $total >= $nb) {
                return $sortie;
            }
            $total++;
            $sortie[] = $c;
        }
        if ($base > $fin) {
            return $sortie;
        }
    }
    return $sortie;
}

/** Heures prises par jour, d'après un fichier iCal. */
function heuresPrises(string $ical, bool $compterLibres): array {
    $lignes = explode("\n", (string) preg_replace("/\r?\n[ \t]/", '', str_replace("\r\n", "\n", $ical)));
    $evts = [];
    $e = null;
    $profondeur = 0;
    foreach ($lignes as $l) {
        $l = rtrim($l);
        if ($l === 'BEGIN:VEVENT') { $e = ['ex' => []]; $profondeur = 0; continue; }
        if ($e === null) { continue; }
        if ($l === 'END:VEVENT') { $evts[] = $e; $e = null; continue; }
        if (strpos($l, 'BEGIN:') === 0) { $profondeur++; continue; }          // rappels (VALARM)
        if (strpos($l, 'END:') === 0) { $profondeur--; continue; }
        if ($profondeur || !preg_match('/^([A-Z-]+)((?:;[^:;="]+=(?:"[^"]*"|[^:;"]*))*):(.*)$/', $l, $m)) { continue; }
        $params = [];
        foreach (array_filter(explode(';', $m[2])) as $p) {
            [$k, $v] = array_pad(explode('=', $p, 2), 2, '');
            $params[strtoupper($k)] = $v;
        }
        switch ($m[1]) {
            case 'DTSTART': $e['debut'] = icalDate($m[3], $params); break;
            case 'DTEND': $e['fin'] = icalDate($m[3], $params); break;
            case 'DURATION': $e['duree'] = $m[3]; break;
            case 'RRULE': $e['regle'] = $m[3]; break;
            case 'EXDATE': foreach (explode(',', $m[3]) as $x) { if ($x = icalDate($x, $params)) { $e['ex'][] = $x[0]->getTimestamp(); } } break;
            case 'RECURRENCE-ID': if ($x = icalDate($m[3], $params)) { $e['remplace'] = $x[0]->getTimestamp(); } break;
            case 'UID': $e['uid'] = $m[3]; break;
            case 'STATUS': $e['statut'] = $m[3]; break;
            case 'TRANSP': $e['libre'] = $m[3] === 'TRANSPARENT'; break;
        }
    }
    $remplaces = [];
    foreach ($evts as $v) {
        if (isset($v['remplace'], $v['uid'])) {
            $remplaces[$v['uid']][] = $v['remplace'];
        }
    }
    $tz = new DateTimeZone(FUSEAU);
    $depart = new DateTimeImmutable('today', $tz);
    $limite = $depart->modify('+' . (HORIZON + 1) . ' days');
    $heures = [];
    foreach ($evts as $v) {
        if (empty($v['debut']) || ($v['statut'] ?? '') === 'CANCELLED' || (!empty($v['libre']) && !$compterLibres)) {
            continue;
        }
        [$debut, $entier] = $v['debut'];
        try {
            if (!empty($v['fin'])) {
                $duree = $v['fin'][0]->getTimestamp() - $debut->getTimestamp();
            } elseif (!empty($v['duree'])) {
                $duree = $debut->add(new DateInterval($v['duree']))->getTimestamp() - $debut->getTimestamp();
            } else {
                $duree = $entier ? 86400 : 0;
            }
            $jours = $entier ? max(1, (int) round($duree / 86400)) : 0;
            $debuts = !empty($v['regle']) && !isset($v['remplace']) ? repetitions($debut, $v['regle'], $limite) : [$debut];
        } catch (Exception $x) {
            continue;
        }
        $sauf = isset($v['remplace']) ? [] : array_merge($v['ex'], $remplaces[$v['uid'] ?? ''] ?? []);
        foreach ($debuts as $d0) {
            if (in_array($d0->getTimestamp(), $sauf, true)) {
                continue;
            }
            $a = $d0->setTimezone($tz);
            $b = $entier ? $a->modify("+$jours days") : $a->setTimestamp($a->getTimestamp() + $duree);
            if ($b <= $depart || $a >= $limite) {
                continue;
            }
            for ($j = max($a->setTime(0, 0), $depart); $j < $b && $j < $limite; $j = $j->modify('+1 day')) {
                $lendemain = $j->modify('+1 day');
                $h = (min($b, $lendemain)->getTimestamp() - max($a, $j)->getTimestamp()) / 3600;
                $cle = $j->format('Y-m-d');
                $heures[$cle] = min(24, round(($heures[$cle] ?? 0) + $h, 2));
            }
        }
    }
    ksort($heures);
    return $heures;
}

/** Télécharge un agenda. Rend [heures par jour, message d'erreur]. */
function lireAgenda(string $url, bool $compterLibres): array {
    $c = curl_init($url);
    $corps = '';
    curl_setopt_array($c, [
        CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12,
        CURLOPT_PROTOCOLS => getenv('AGENDA_ESSAI') ? CURLPROTO_HTTP : CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'tom-bigot.fr agenda',
        CURLOPT_WRITEFUNCTION => static function ($c, $bloc) use (&$corps) {
            $corps .= $bloc;
            return strlen($corps) > 8000000 ? 0 : strlen($bloc);
        },
    ]);
    $ok = curl_exec($c);
    $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    curl_close($c);
    if (!$ok || $code !== 200) {
        return [null, $code === 404 ? "Cet agenda n'existe plus à cette adresse." : "L'agenda n'a pas répondu."];
    }
    if (strpos($corps, 'BEGIN:VCALENDAR') === false) {
        return [null, "Cette adresse n'est pas celle d'un agenda. Il faut l'adresse secrète au format iCal."];
    }
    return [heuresPrises($corps, $compterLibres), ''];
}

/** Relit les agendas reliés s'ils datent de plus de 15 minutes. */
function rafraichir(bool $force = false): void {
    $d = donnees();
    foreach ($d['agendas'] as $a) {
        if (!$force && $a['lu'] > time() - 900) {
            continue;
        }
        [$heures, $erreur] = lireAgenda($a['url'], $a['libres']);
        donnees(static function (array &$d) use ($a, $heures, $erreur) {
            foreach ($d['agendas'] as &$x) {
                if ($x['id'] === $a['id']) {
                    $x['lu'] = time();
                    $x['erreur'] = $erreur;
                    if ($heures !== null) {
                        $x['heures'] = $heures;      // en cas de panne, on garde la dernière lecture
                    }
                }
            }
        });
    }
}

/** État de chaque jour : le choix fait à la main passe avant les agendas reliés. */
function etats(array $d): array {
    $jours = [];
    foreach ($d['agendas'] as $a) {
        foreach ($a['heures'] as $j => $h) {
            $jours[$j] = ($jours[$j] ?? 0) + $h;
        }
    }
    $jours = array_map(static fn($h) => 'pris', array_filter($jours, static fn($h) => $h >= $d['duree']));
    foreach ($d['jours'] as $j => $x) {
        if ($x['etat'] === 'libre') {
            unset($jours[$j]);
        } else {
            $jours[$j] = $x['etat'];
        }
    }
    $auj = date('Y-m-d');
    $jours = array_filter($jours, static fn($j) => $j >= $auj, ARRAY_FILTER_USE_KEY);
    ksort($jours);
    return $jours;
}

/* ------------------------------------------------------------------ gestion */

function connecte(array $d): bool {
    $c = $_COOKIE[COOKIE] ?? '';
    return is_string($c) && $c !== '' && ($d['sessions'][hash('sha256', $c)] ?? 0) > time();
}

function poserCookie(string $valeur, int $expire): void {
    setcookie(COOKIE, $valeur, ['expires' => $expire, 'path' => '/agenda/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
}

function vueGestion(array $d): array {
    return [
        'publie' => $d['publie'], 'duree' => $d['duree'], 'etats' => (object) etats($d),
        'jours' => (object) array_filter($d['jours'], static fn($j) => $j >= date('Y-m-d'), ARRAY_FILTER_USE_KEY),
        'demandes' => array_reverse($d['demandes']),
        'agendas' => array_map(static fn($a) => [
            'id' => $a['id'], 'nom' => $a['nom'], 'libres' => $a['libres'], 'lu' => $a['lu'], 'erreur' => $a['erreur'],
            'pris' => count(array_filter($a['heures'], static fn($h) => $h >= $d['duree'])),
        ], $d['agendas']),
    ];
}

/** Les demandes ne sont gardées que six mois après leur dernière date. */
function menage(array &$d): void {
    $limite = date('Y-m-d', strtotime('-6 months'));
    $hier = date('Y-m-d', strtotime('-1 day'));
    $d['demandes'] = array_values(array_filter($d['demandes'], static fn($x) => (end($x['dates']) ?: '') >= $limite));
    $d['jours'] = array_filter($d['jours'], static fn($j) => $j >= $hier, ARRAY_FILTER_USE_KEY);
    $d['liens'] = array_filter($d['liens'], static fn($t) => $t > time());
    $d['sessions'] = array_filter($d['sessions'], static fn($t) => $t > time());
}

/* ---------------------------------------------------------------- aiguillage */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $d = donnees();
    repondre(['publie' => $d['publie'], 'jours' => (object) ($d['publie'] ? etats($d) : []), 'aujourdhui' => date('Y-m-d')]);
    if ($d['agendas'] && function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();      // le visiteur a sa réponse, la relecture se fait ensuite
    }
    rafraichir();
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_X_AGENDA'] ?? '') !== '1') {
    arreter('Demande refusée.', 405);
}
$q = json_decode((string) file_get_contents('php://input', false, null, 0, 60000), true);
if (!is_array($q)) {
    arreter('Demande illisible.');
}
$action = $q['action'] ?? '';

if ($action === 'demande') {
    $nom = ligne($q['nom'] ?? '', 80);
    $structure = ligne($q['structure'] ?? '', 120);
    $email = ligne($q['email'] ?? '', 160);
    $tel = ligne($q['tel'] ?? '', 30);
    $message = paragraphe($q['message'] ?? '', 2000);
    $jours = dates($q['dates'] ?? []);
    if (!empty($q['site']) || (int) ($q['duree'] ?? 0) < 2500) {
        repondre(['ok' => true]);      // un robot remplit le champ caché ou va trop vite
        exit;
    }
    if (!$jours) { arreter('Choisissez au moins un jour à venir dans le calendrier.'); }
    if ($nom === '') { arreter('Indiquez votre nom.'); }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { arreter('Cette adresse email ne semble pas complète.'); }
    $demande = [
        'id' => bin2hex(random_bytes(6)), 'cree' => time(), 'etat' => 'attente', 'dates' => $jours,
        'nom' => $nom, 'structure' => $structure, 'email' => $email, 'tel' => $tel, 'message' => $message,
    ];
    $refus = donnees(static function (array &$d) use (&$demande) {
        menage($d);
        if (!passage($d, 'demande:' . visiteur($d), 5, 3600) || !passage($d, 'demandes', 40, 86400)) {
            return 'trop';
        }
        if ($d['publie']) {
            $pris = array_filter(etats($d), static fn($e) => $e === 'pris');
            if (array_intersect($demande['dates'], array_keys($pris))) {
                return 'pris';
            }
        }
        $d['demandes'][] = $demande;
        return '';
    });
    if ($refus === 'trop') { arreter('Trop de demandes envoyées. Écrivez-moi à ' . PROPRIETAIRE . '.', 429); }
    if ($refus === 'pris') { arreter("Un des jours choisis vient d'être pris. Le calendrier est à jour, choisissez à nouveau.", 409); }
    $qui = $nom . ($structure ? " ($structure)" : '');
    envoyer(
        PROPRIETAIRE,
        "Demande de dates : $qui, " . enClair($jours),
        "$qui te propose : " . enClair($jours) . ".\n\nEmail : $email\n" . ($tel ? "Téléphone : $tel\n" : '')
        . ($message ? "\nMessage :\n$message\n" : '')
        . "\nAccepter ou refuser : " . SITE . "/agenda/gestion/\n\nRépondre à cet email écrit directement à $nom.\n",
        $email, 'Agenda tom-bigot.fr'
    );
    repondre(['ok' => true, 'dates' => enClair($jours)]);
    exit;
}

if ($action === 'lien') {
    $cle = bin2hex(random_bytes(32));
    $ok = donnees(static function (array &$d) use ($cle) {
        menage($d);
        if (!passage($d, 'liens', 4, 1800)) {
            return false;
        }
        $d['liens'][hash('sha256', $cle)] = time() + DUREE_LIEN;
        return true;
    });
    if (!$ok) { arreter('Quatre liens viennent déjà de partir. Regarde tes emails, ou réessaie dans une demi-heure.', 429); }
    $parti = envoyer(
        PROPRIETAIRE, 'Ton lien pour gérer ton agenda',
        "Ouvre ce lien pour gérer tes disponibilités :\n\n" . SITE . "/agenda/gestion/#cle=$cle\n\nIl marche une seule fois, pendant 20 minutes.\nSi tu n'as rien demandé, ignore ce message : sans ce lien, personne ne peut entrer.\n",
        PROPRIETAIRE, 'Agenda tom-bigot.fr'
    );
    if (!$parti) { arreter("L'email n'est pas parti. Réessaie dans quelques minutes.", 502); }
    repondre(['ok' => true]);
    exit;
}

if ($action === 'ouvrir') {
    $cle = is_string($q['cle'] ?? null) ? $q['cle'] : '';
    $session = bin2hex(random_bytes(32));
    $fin = time() + DUREE_SESSION;
    $r = donnees(static function (array &$d) use ($cle, $session, $fin) {
        menage($d);
        if (!passage($d, 'ouvrir:' . visiteur($d), 10, 3600)) {
            return false;
        }
        $h = hash('sha256', $cle);
        if (!isset($d['liens'][$h])) {
            return false;
        }
        unset($d['liens'][$h]);
        $d['sessions'][hash('sha256', $session)] = $fin;
        return true;
    });
    if (!$r) { arreter('Ce lien a déjà servi ou a expiré. Demandes-en un nouveau.', 403); }
    poserCookie($session, $fin);
    repondre(['ok' => true]);
    exit;
}

/* À partir d'ici, il faut être connecté. */
if (!connecte(donnees())) {
    arreter('Connexion nécessaire.', 401);
}

switch ($action) {
    case 'etat':
        rafraichir();
        break;

    case 'fermer':
        donnees(static function (array &$d) { unset($d['sessions'][hash('sha256', (string) $_COOKIE[COOKIE])]); });
        poserCookie('', 1);
        repondre(['ok' => true]);
        exit;

    case 'publier':
        donnees(static function (array &$d) use ($q) { $d['publie'] = !empty($q['oui']); });
        break;

    case 'jours':
        $etat = $q['etat'] ?? '';
        if (!in_array($etat, ['libre', 'option', 'pris', 'auto'], true)) { arreter('État inconnu.'); }
        $note = ligne($q['note'] ?? '', 120);
        $liste = dates($q['dates'] ?? [], HORIZON);
        donnees(static function (array &$d) use ($liste, $etat, $note) {
            foreach ($liste as $j) {
                if ($etat === 'auto') {
                    unset($d['jours'][$j]);
                } else {
                    $d['jours'][$j] = ['etat' => $etat, 'note' => $note !== '' ? $note : ($d['jours'][$j]['note'] ?? '')];
                }
            }
        });
        break;

    case 'repondre':
        $oui = ($q['reponse'] ?? '') === 'accepter';
        $mot = paragraphe($q['message'] ?? '', 2000);
        $x = donnees(static function (array &$d) use ($q, $oui) {
            foreach ($d['demandes'] as &$x) {
                if ($x['id'] === ($q['id'] ?? '') && $x['etat'] === 'attente') {
                    $x['etat'] = $oui ? 'acceptee' : 'refusee';
                    $x['repondu'] = time();
                    if ($oui) {
                        foreach ($x['dates'] as $j) {
                            $d['jours'][$j] = ['etat' => 'pris', 'note' => $x['structure'] ?: $x['nom']];
                        }
                    }
                    return $x;
                }
            }
            return null;
        });
        if (!$x) { arreter('Cette demande a déjà reçu une réponse.', 409); }
        $parti = envoyer(
            $x['email'],
            ($oui ? 'Dates confirmées : ' : 'Votre demande pour le ') . enClair($x['dates']),
            "Bonjour {$x['nom']},\n\n"
            . ($oui ? 'Merci pour votre proposition. Je vous confirme ma disponibilité : ' . enClair($x['dates']) . '.'
                    : 'Merci pour votre proposition. Je ne suis malheureusement pas disponible : ' . enClair($x['dates']) . '.')
            . ($mot ? "\n\n$mot" : '')
            . "\n\nVous pouvez répondre directement à cet email.\n\nTom Bigot\n" . SITE . "\n"
        );
        $avis = $parti ? 'La réponse est partie à ' . $x['email'] . '.' : "Ta réponse est enregistrée, mais l'email n'est pas parti. Écris à " . $x['email'] . '.';
        break;

    case 'relier':
        $url = trim((string) ($q['url'] ?? ''));
        $url = (string) preg_replace('#^webcal://#i', 'https://', $url);
        if (!preg_match(getenv('AGENDA_ESSAI') ? '#^https?://#i' : '#^https://[^/\s:@]+\.[a-z]{2,}/#i', $url) || strlen($url) > 600) {
            arreter("Colle l'adresse complète de l'agenda, elle commence par https://");
        }
        $libres = !empty($q['libres']);
        [$heures, $erreur] = lireAgenda($url, $libres);
        if ($heures === null) { arreter($erreur, 422); }
        $a = ['id' => bin2hex(random_bytes(6)), 'nom' => ligne($q['nom'] ?? '', 40) ?: 'Mon agenda', 'url' => $url, 'libres' => $libres, 'heures' => $heures, 'lu' => time(), 'erreur' => ''];
        donnees(static function (array &$d) use ($a) {
            $d['agendas'] = array_values(array_filter($d['agendas'], static fn($x) => $x['url'] !== $a['url']));
            if (count($d['agendas']) < 6) {
                $d['agendas'][] = $a;
            }
        });
        break;

    case 'delier':
        donnees(static function (array &$d) use ($q) {
            $d['agendas'] = array_values(array_filter($d['agendas'], static fn($x) => $x['id'] !== ($q['id'] ?? '')));
        });
        break;

    case 'duree':
        donnees(static function (array &$d) use ($q) { $d['duree'] = max(1, min(10, (int) ($q['heures'] ?? 3))); });
        break;

    default:
        arreter('Action inconnue.');
}
repondre(vueGestion(donnees()) + (isset($avis) ? ['avis' => $avis] : []));
