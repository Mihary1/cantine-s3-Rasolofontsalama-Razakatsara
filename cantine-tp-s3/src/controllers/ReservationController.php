<?php

namespace App\Controllers;

use DateTime;

class ReservationController
{
    public static function verifierR3($dateDebut, $dateJour)
    {
        $debut = new DateTime($dateDebut);
        $jour = new DateTime($dateJour);

        $difference = $jour->diff($debut)->days;

        if ($debut <= $jour || $difference < 2) {
            return "R3 : Le premier jour doit être au moins 2 jours après la date du jour.";
        }

        return null;
    }



    public static function verifierR4($dateDebut, $dateFin, $couverts, $pdo)
    {
        // Créer les dates
        $debut = new DateTime($dateDebut);
        $fin = new DateTime($dateFin);

        // Parcourir chaque jour de la période
        while ($debut <= $fin) {

            // Récupérer la date actuelle
            $date = $debut->format('Y-m-d');

            // Calculer les couverts déjà réservés ce jour
            $sql = "SELECT SUM(couverts)
                FROM reservations
                WHERE statut = 'confirmee'
                AND date_debut <= ?
                AND date_fin >= ?";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([$date, $date]);

            $total = (int) $stmt->fetchColumn();

            // Vérifier si la capacité dépasse 120
            if ($total + $couverts > 120) {
                return "R4 : La capacité maximale de 120 couverts est dépassée le " . $date;
            }

            // Passer au jour suivant
            $debut->modify('+1 day');
        }

        return null;
    }
    public static function reserver()
    {
        $dateDebut = $_POST['date_debut'] ?? '';
        $dateJour = $_POST['date_jour'] ?? '';

        // Vérification R3
        $message = self::verifierR3($dateDebut, $dateJour);

        if ($message != null) {
            echo $message;
            return;
        }

        echo "R3 acceptée !";
    }
}
