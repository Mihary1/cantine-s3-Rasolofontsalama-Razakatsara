<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use DateTime;
use PDO;
use Throwable;

class ReservationController
{
    public static function annuler(string $id): void
    {
        $pdo = Database::connexion();
        $donnees = \Flight::request()->data->getData();
        $dateJour = (string) ($donnees['date_jour'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $reservation = $stmt->fetch();

        if ($reservation === false) {
            $message = 'R8 : numéro de réservation inconnu.';
            $type = 'erreur';
        } elseif ($reservation['statut'] === 'annulee') {
            $message = 'R8 : réservation déjà annulée.';
            $type = 'erreur';
        } else {
            $jour = DateTime::createFromFormat('!Y-m-d', $dateJour);
            $debut = DateTime::createFromFormat('!Y-m-d', (string) $reservation['date_debut']);
            $dateJourValide = $jour !== false && $jour->format('Y-m-d') === $dateJour;

            if (!$dateJourValide || $debut === false) {
                $message = 'R8 : date du jour incorrecte.';
                $type = 'erreur';
            } else {
                $ecart = (int) $jour->diff($debut)->format('%r%a');

                if ($ecart < 0) {
                    $message = 'R8 : la réservation a déjà commencé.';
                    $type = 'erreur';
                } else {
                    $pourcentage = 0;
                    if ($ecart >= 7) {
                        $pourcentage = 100;
                    } elseif ($ecart >= 3) {
                        $pourcentage = 50;
                    }

                    $remboursement = intdiv((int) $reservation['montant'] * $pourcentage, 100);
                    $update = $pdo->prepare(
                        "UPDATE reservations
                         SET statut = 'annulee',
                             date_annulation = :date_annulation,
                             remboursement = :remboursement
                         WHERE id = :id"
                    );
                    $update->execute([
                        ':date_annulation' => $dateJour,
                        ':remboursement' => $remboursement,
                        ':id' => $id,
                    ]);

                    $message = 'Réservation annulée. Remboursement : ' . number_format($remboursement, 0, '', ' ') . ' Ar';
                    $type = 'succes';
                }
            }
        }

        \Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => $message,
            'type' => $type,
            'saisie' => [],
            'dateJour' => $dateJour,
        ]);
    }

    public static function reserver(): void
    {
        $pdo = Database::connexion();
        $donnees = \Flight::request()->data->getData();

        $saisie = [
            'client' => $donnees['client'] ?? '',
            'menu' => $donnees['menu'] ?? '',
            'couverts' => $donnees['couverts'] ?? '',
            'date_debut' => $donnees['date_debut'] ?? '',
            'date_fin' => $donnees['date_fin'] ?? '',
        ];
        $dateJour = (string) ($donnees['date_jour'] ?? '2026-03-02');
        $client = trim((string) $saisie['client']);
        $menu = (string) $saisie['menu'];
        $couvertsTexte = trim((string) $saisie['couverts']);
        $dateDebut = (string) $saisie['date_debut'];
        $dateFin = (string) $saisie['date_fin'];

        $message = null;
        $type = 'succes';

        $erreurR1 = self::verifierR1($pdo, $client, $menu, $couvertsTexte);
        if ($erreurR1 !== null) {
            $message = $erreurR1;
            $type = 'erreur';
        }

        if ($message === null) {
            $erreurR2 = self::verifierR2($dateDebut, $dateFin);
            if ($erreurR2 !== null) {
                $message = $erreurR2;
                $type = 'erreur';
            }
        }

        if ($message === null) {
            $erreurR3 = self::verifierR3($dateDebut, $dateJour);
            if ($erreurR3 !== null) {
                $message = $erreurR3;
                $type = 'erreur';
            }
        }

        if ($message === null) {
            $erreurR4 = self::verifierR4($dateDebut, $dateFin, (int) $couvertsTexte, $pdo);
            if ($erreurR4 !== null) {
                $message = $erreurR4;
                $type = 'erreur';
            }
        }

        if ($message === null) {
            try {
                $stmtMenu = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
                $stmtMenu->execute([':code' => $menu]);
                $prixCouvert = (int) $stmtMenu->fetchColumn();
                $montant = self::calculerMontant(
                    (int) $couvertsTexte,
                    $dateDebut,
                    $dateFin,
                    $dateJour,
                    $prixCouvert
                );

                $stmt = $pdo->prepare(
                    'INSERT INTO reservations
                        (client, menu, couverts, date_debut, date_fin, montant, statut,
                         date_reservation, date_annulation, remboursement)
                     VALUES
                        (:client, :menu, :couverts, :date_debut, :date_fin, :montant, :statut,
                         :date_reservation, NULL, 0)'
                );
                $stmt->execute([
                    ':client' => $client,
                    ':menu' => $menu,
                    ':couverts' => (int) $couvertsTexte,
                    ':date_debut' => $dateDebut,
                    ':date_fin' => $dateFin,
                    ':montant' => $montant,
                    ':statut' => 'confirmee',
                    ':date_reservation' => $dateJour,
                ]);
                $montantAffiche = number_format($montant, 0, '', ' ');
                $message = 'Réservation enregistrée. Montant : ' . $montantAffiche . ' Ar';
            } catch (Throwable $e) {
                $message = 'Impossible d\'enregistrer la réservation.';
                $type = 'erreur';
            }
        }

        \Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => $message,
            'type' => $type,
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
    }

    public static function verifierR1(PDO $pdo, string $client, string $menu, string $couvertsTexte): ?string
    {
        $stmtMenu = $pdo->prepare('SELECT COUNT(*) FROM menus WHERE code = :code');
        $stmtMenu->execute([':code' => $menu]);
        $menuExiste = (int) $stmtMenu->fetchColumn() === 1;

        if (
            mb_strlen($client) < 1
            || mb_strlen($client) > 40
            || !preg_match('/^[0-9]+$/D', $couvertsTexte)
            || (int) $couvertsTexte < 1
            || (int) $couvertsTexte > 50
            || !$menuExiste
        ) {
            return 'R1 : saisies incorrectes.';
        }

        return null;
    }

    public static function verifierR2(string $dateDebut, string $dateFin): ?string
    {
        $debut = DateTime::createFromFormat('!Y-m-d', $dateDebut);
        $fin = DateTime::createFromFormat('!Y-m-d', $dateFin);

        if (
            $debut === false
            || $fin === false
            || $debut->format('Y-m-d') !== $dateDebut
            || $fin->format('Y-m-d') !== $dateFin
        ) {
            return 'R2 : les dates sont incorrectes.';
        }

        if ($fin < $debut) {
            return 'R2 : la date de fin est avant la date de début.';
        }

        $duree = (int) $debut->diff($fin)->format('%r%a') + 1;
        if ($duree > 5) {
            return 'R2 : la durée maximale est de 5 jours.';
        }

        return null;
    }

    public static function verifierR3(string $dateDebut, string $dateJour): ?string
    {
        $debut = DateTime::createFromFormat('!Y-m-d', $dateDebut);
        $jour = DateTime::createFromFormat('!Y-m-d', $dateJour);
        if ($debut === false || $jour === false) {
            return 'R3 : la date du jour ou la date de début est incorrecte.';
        }

        $ecart = intdiv($debut->getTimestamp() - $jour->getTimestamp(), 86400);
        if ($ecart < 2) {
            return 'R3 : Le premier jour doit être au moins 2 jours après la date du jour.';
        }

        return null;
    }

    public static function verifierR4(string $dateDebut, string $dateFin, int $couverts, PDO $pdo): ?string
    {
        $jour = DateTime::createFromFormat('!Y-m-d', $dateDebut);
        $fin = DateTime::createFromFormat('!Y-m-d', $dateFin);

        if ($jour === false || $fin === false) {
            return 'R2 : les dates sont incorrectes.';
        }

        while ($jour <= $fin) {
            $date = $jour->format('Y-m-d');
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(couverts), 0)
                 FROM reservations
                 WHERE statut = 'confirmee'
                   AND date_debut <= :date
                   AND date_fin >= :date"
            );
            $stmt->execute([':date' => $date]);
            $total = (int) $stmt->fetchColumn();

            if ($total + $couverts > 120) {
                return 'R4 : La capacité maximale de 120 couverts est dépassée le ' . $date;
            }

            $jour->modify('+1 day');
        }

        return null;
    }

    // R5 : Calculer le prix de base et la majoration express
    public static function calculerR5($couverts, $dateDebut, $dateFin, $dateJour, $prixCouvert)
    {
        // Calculer le nombre de jours de réservation
        $debut = new DateTime($dateDebut);
        $fin = new DateTime($dateFin);

        $nbJours = $debut->diff($fin)->days + 1;

        // Calculer le nombre total de repas
        $repas = $couverts * $nbJours;

        // Prix de base
        $prixBase = $repas * $prixCouvert;

        // Calculer l'écart entre la date du jour et le début
        $jour = new DateTime($dateJour);
        $ecart = $jour->diff($debut)->days;

        // Majoration express entre 2 et 4 jours
        if ($ecart >= 2 && $ecart <= 4) {
            $majoration = intdiv($prixBase * 10, 100);
            $prixBase = $prixBase + $majoration;
        }

        return $prixBase;
    }


    // R6 : Remise de 10 % si le nombre de repas est supérieur ou égal à 100
    public static function calculerR6($montant, $couverts, $dateDebut, $dateFin)
    {
        $debut = new DateTime($dateDebut);
        $fin = new DateTime($dateFin);

        $nbJours = $debut->diff($fin)->days + 1;

        $repas = $couverts * $nbJours;

        if ($repas >= 100) {
            $remise = intdiv($montant * 10, 100);
            $montant = $montant - $remise;
        }

        return $montant;
    }


    // R7 : Arrondir à la centaine supérieure
    public static function calculerR7($montant)
    {
        return intdiv($montant + 99, 100) * 100;
    }


    // Fonction qui applique R5, R6 et R7
    public static function calculerMontant($couverts, $dateDebut, $dateFin, $dateJour, $prixCouvert)
    {
        // R5
        $montant = self::calculerR5(
            $couverts,
            $dateDebut,
            $dateFin,
            $dateJour,
            $prixCouvert
        );

        // R6
        $montant = self::calculerR6(
            $montant,
            $couverts,
            $dateDebut,
            $dateFin
        );

        // R7
        $montant = self::calculerR7($montant);

        return $montant;
    }
}
