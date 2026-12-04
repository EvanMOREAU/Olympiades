<?php

namespace App\Enum;

/**
 * Catalogue des épreuves.
 *
 * - « Blagues de tonton » est un duel avec file de remplaçants (rires, éliminations).
 * - Toutes les autres épreuves sont « à points » : l'arbitre juge en direct, attribue les points d'épreuve
 *   (boutons − / + sur son téléphone) puis termine l'épreuve ; l'équipe qui a le plus de points l'emporte.
 */
enum MiniGame: string
{
    case JokesOfTonton = 'jokes_of_tonton';
    case GobeletInfernal = 'gobelet_infernal';
    case TransfertBonbons = 'transfert_bonbons';
    case SouffleChampion = 'souffle_champion';
    case RelaisChaussettes = 'relais_chaussettes';
    case PlateauMystere = 'plateau_mystere';
    case MemoirePlateau = 'memoire_plateau';
    case MotInterdit = 'mot_interdit';
    case CalculImpossible = 'calcul_impossible';
    case MemoireMusicale = 'memoire_musicale';
    case MomiePapier = 'momie_papier';
    case DessinAveugle = 'dessin_aveugle';
    case DefiMannequin = 'defi_mannequin';
    case VendeurImpossible = 'vendeur_impossible';
    case DoublageExpress = 'doublage_express';
    case BluffAnecdotes = 'bluff_anecdotes';
    case BlindTest = 'blind_test';
    case BopIt = 'bop_it';

    /** Duel avec remplacements (seule épreuve avec la mécanique « a rigolé »). */
    public function isDuel(): bool
    {
        return self::JokesOfTonton === $this;
    }

    public function label(): string
    {
        return $this->spec()['label'];
    }

    public function emoji(): string
    {
        return $this->spec()['emoji'];
    }

    public function tagline(): string
    {
        return $this->spec()['tagline'];
    }

    /**
     * Épreuve avec un déroulé propre piloté par l'application (manches du blind test, passages du Bop It) :
     * les points d'épreuve ne se donnent pas à la main avec les boutons + / −.
     */
    public function hasOwnScoring(): bool
    {
        return self::BlindTest === $this;
    }

    /**
     * Bop It : défis tirés au sort pour chaque passage, avec leur multiplicateur de score.
     *
     * @return list<array{label: string, mult: int}>
     */
    public function challenges(): array
    {
        return $this->spec()['challenges'] ?? [];
    }

    /** Points d'équipe proposés par défaut au vainqueur de l'épreuve. */
    public function defaultPoints(): int
    {
        return 10;
    }

    /** Nombre de joueurs par équipe proposé par défaut (les équipes plus petites s'adaptent). */
    public function defaultPerTeam(): int
    {
        return $this->spec()['perTeam'];
    }

    /** Épreuve où l'on compte beaucoup de points : l'arbitre dispose aussi de boutons ±5. */
    public function hasBigScores(): bool
    {
        return $this->spec()['big'] ?? false;
    }

    /** @return list<string> règles affichées à tout le monde */
    public function rules(): array
    {
        return $this->spec()['rules'];
    }

    /** @return list<string> conseils réservés à l'arbitre (barème, points secrets, matériel…) */
    public function refereeNotes(): array
    {
        return $this->spec()['notes'] ?? [];
    }

    /** Intitulé du paquet de cartes de l'arbitre (null : pas de paquet). */
    public function deckLabel(): ?string
    {
        return $this->spec()['deckLabel'] ?? null;
    }

    /** @return list<string> cartes que l'arbitre peut tirer au hasard */
    public function deck(): array
    {
        return $this->spec()['deck'] ?? [];
    }

    /**
     * Mode des cartes : « team » (une carte par équipe, pour le joueur en piste et l'arbitre qui la surveille),
     * « all » (une carte commune, annoncée à tout le monde : TV et téléphones) ou null (pas de cartes).
     */
    public function cardMode(): ?string
    {
        if ([] === $this->deck()) {
            return null;
        }

        return match ($this) {
            self::CalculImpossible, self::DefiMannequin, self::DoublageExpress => 'all',
            default => 'team',
        };
    }

    /** Carte par équipe : visible du joueur en piste (« actor ») ou seulement de l'arbitre (« referee »). */
    public function cardAudience(): string
    {
        return self::DessinAveugle === $this ? 'referee' : 'actor';
    }

    /**
     * Vidéo explicative des règles : fichier public/video_regles/<jeu>.json produit par build.py
     * (vidéo + phrases lues à voix haute, avec leur instant et leur enregistrement).
     *
     * @return array{src: string, narration: list<array{at: float, text: string, audio?: string}>}|null
     */
    public function video(): ?array
    {
        static $cache = [];
        if (!\array_key_exists($this->value, $cache)) {
            $file = \dirname(__DIR__, 2).'/public/video_regles/'.$this->value.'.json';
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            $cache[$this->value] = \is_array($data) && isset($data['src'], $data['narration']) ? $data : null;
        }

        return $cache[$this->value];
    }

    /** Durée du chrono (secondes) que l'arbitre peut lancer, ou null. */
    public function timerSeconds(): ?int
    {
        return match ($this) {
            self::TransfertBonbons, self::PlateauMystere => 30,
            self::SouffleChampion, self::MotInterdit, self::MomiePapier => 60,
            self::VendeurImpossible => 45,
            self::DefiMannequin => 10,
            self::BlindTest => 120, // temps de restitution des listes
            default => null,
        };
    }

    /** Un seul joueur à la fois est « en piste » dans chaque équipe (relais, orateur, dessinateur…). */
    public function hasTurns(): bool
    {
        return match ($this) {
            self::JokesOfTonton, self::PlateauMystere, self::MemoirePlateau, self::CalculImpossible,
            self::MemoireMusicale, self::DefiMannequin, self::BlindTest, self::BopIt => false,
            default => true,
        };
    }

    /** Rôle du joueur en piste. */
    public function actorLabel(): string
    {
        return match ($this) {
            self::MotInterdit => 'fait deviner',
            self::DessinAveugle => 'dessine, les yeux bandés',
            self::VendeurImpossible => 'vend l\'objet',
            self::MomiePapier => 'est la momie',
            self::BluffAnecdotes => 'raconte ses anecdotes',
            self::DoublageExpress => 'double la scène',
            self::GobeletInfernal, self::RelaisChaussettes => 'court',
            default => 'joue',
        };
    }

    /**
     * @return array{label: string, emoji: string, tagline: string, perTeam: int, big?: bool, rules: list<string>, notes?: list<string>, deckLabel?: string, deck?: list<string>}
     */
    private function spec(): array
    {
        static $specs = null;
        $specs ??= require dirname(__DIR__, 2).'/config/minigames.php';

        return $specs[$this->value];
    }
}
