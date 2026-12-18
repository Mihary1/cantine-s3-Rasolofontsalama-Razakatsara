<?php
declare(strict_types=1);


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
Flight::route(
    'POST /reserver',
    ['App\Controllers\ReservationController', 'reserver']
);

Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();

    $saisie = [
        'client' => $donnees['client'] ?? '',
        'menu' => $donnees['menu'] ?? '',
        'couverts' => $donnees['couverts'] ?? '',
        'date_debut' => $donnees['date_debut'] ?? '',
        'date_fin' => $donnees['date_fin'] ?? '',
    ];
    $dateJour = $donnees['date_jour'] ?? '2026-03-02';

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO reservations
                (client, menu, couverts, date_debut, date_fin, montant, statut,
                 date_reservation, date_annulation, remboursement)
             VALUES
                (:client, :menu, :couverts, :date_debut, :date_fin, 0, :statut,
                 :date_reservation, NULL, 0)'
        );
        $stmt->execute([
            ':client' => $saisie['client'],
            ':menu' => $saisie['menu'],
            ':couverts' => $saisie['couverts'],
            ':date_debut' => $saisie['date_debut'],
            ':date_fin' => $saisie['date_fin'],
            ':statut' => 'confirmee',
            ':date_reservation' => $dateJour,
        ]);

        $message = 'Réservation enregistrée.';
        $type = 'succes';
    } catch (Throwable $e) {
        $message = 'Impossible d\'enregistrer la réservation.';
        $type = 'erreur';
    }

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => $saisie,
        'dateJour' => $dateJour,
    ]);
});

Flight::start();
