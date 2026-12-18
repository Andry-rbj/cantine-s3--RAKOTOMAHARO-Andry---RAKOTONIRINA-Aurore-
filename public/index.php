<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
Flight::route('GET /', function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,        // texte affiché en haut de page
        'type' => 'succes',       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);
});

// Vos routes sont à ajouter ici, avant Flight::start() (voir ENONCE.md).
// T1 : POST /reserver
Flight::route('POST /reserver', function () {

    $pdo = Database::connexion();

    // 1. Récupération des champs
    $client = trim($_POST['client'] ?? '');
    $menu = trim($_POST['menu'] ?? '');
    $couvertsTexte = trim($_POST['couverts'] ?? '');
    $dateDebut = trim($_POST['date_debut'] ?? '');
    $dateFin = trim($_POST['date_fin'] ?? '');
    $dateJour = trim($_POST['date_jour'] ?? '');

    $saisie = [
        'client' => $client,
        'menu' => $menu,
        'couverts' => $couvertsTexte,
        'date_debut' => $dateDebut,
        'date_fin' => $dateFin,
    ];

    $message = null;
    $type = 'erreur';

    // Fonction de vérification des dates AAAA-MM-JJ
    $dateValide = static function (string $date): bool {
        $objet = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $objet !== false
            && $objet->format('Y-m-d') === $date;
    };


    // ==========================================
    // R1 : SAISIES CORRECTES
    // ==========================================

    if (
        mb_strlen($client, 'UTF-8') < 1
        || mb_strlen($client, 'UTF-8') > 40
        || !preg_match('/^[0-9]+$/', $couvertsTexte)
        || (int) $couvertsTexte < 1
        || (int) $couvertsTexte > 50
    ) {
        $message = 'R1 : nom ou nombre de couverts invalide.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM menus WHERE code = ?'
        );

        $stmt->execute([$menu]);

        if ((int) $stmt->fetchColumn() === 0) {
            $message = 'R1 : menu inexistant.';
        }
    }


    // ==========================================
    // R2 : DATES CORRECTES
    // ==========================================

    if ($message === null) {

        if (
            !$dateValide($dateDebut)
            || !$dateValide($dateFin)
        ) {
            $message = 'R2 : format ou date invalide.';
        } else {

            $debut = new DateTimeImmutable($dateDebut);
            $fin = new DateTimeImmutable($dateFin);

            $duree = (int) $debut->diff($fin)->format('%r%a');

            if ($duree < 0 || $duree > 4) {
                $message = 'R2 : période invalide, maximum 5 jours.';
            }
        }
    }


    // ==========================================
    // R3 : DELAI DE PREPARATION
    // ==========================================

    if ($message === null) {

        if (!$dateValide($dateJour)) {

            $message = 'R3 : date du jour invalide.';

        } else {

            $limite = (new DateTimeImmutable($dateJour))
                ->modify('+2 days');

            if ($debut < $limite) {
                $message = 'R3 : le premier jour doit être au moins 2 jours après la date du jour.';
            }
        }
    }


    // ==========================================
    // R4 : DISPONIBILITE DES COUVERTS
    // ==========================================

    if ($message === null) {

        $couverts = (int) $couvertsTexte;

        $requete = $pdo->prepare(
            "SELECT COALESCE(SUM(couverts), 0)
             FROM reservations
             WHERE statut = 'confirmee'
             AND date_debut <= ?
             AND date_fin >= ?"
        );

        // Parcours de chaque jour de la réservation
        $periode = new DatePeriod(
            $debut,
            new DateInterval('P1D'),
            $fin->modify('+1 day')
        );

        foreach ($periode as $jour) {

            $date = $jour->format('Y-m-d');

            $requete->execute([$date, $date]);

            $dejaReserves = (int) $requete->fetchColumn();

            if ($dejaReserves + $couverts > 120) {

                $message = 'R4 : capacité maximale de 120 couverts dépassée le ' . $date . '.';

                break;
            }
        }
    }


    // ==========================================
    // ENREGISTREMENT DE LA RESERVATION
    // ==========================================

    if ($message === null) {

        $stmt = $pdo->prepare(
            "INSERT INTO reservations
            (
                client,
                menu,
                couverts,
                date_debut,
                date_fin,
                montant,
                statut,
                date_reservation
            )
            VALUES (?, ?, ?, ?, ?, 0, 'confirmee', ?)"
        );

        $stmt->execute([
            $client,
            $menu,
            (int) $couvertsTexte,
            $dateDebut,
            $dateFin,
            $dateJour
        ]);

        $message = 'Réservation enregistrée avec succès.';
        $type = 'succes';
    }


    // ==========================================
    // REAFFICHAGE DE LA PAGE
    // ==========================================

    Flight::render('accueil', [

        'reservations' => $pdo->query(
            'SELECT * FROM reservations ORDER BY date_debut, id'
        )->fetchAll(),

        'menus' => $pdo->query(
            'SELECT code, libelle, prix FROM menus ORDER BY prix'
        )->fetchAll(),

        'message' => $message,
        'type' => $type,
        'saisie' => $saisie,
        'dateJour' => $dateJour ?: '2026-03-02',
    ]);
});


Flight::start();
