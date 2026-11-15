<?php
// =====================================================================
// Comptes des élèves : numéro d'élève + mot de passe.
//   - créés dans l'admin (onglet Students) : accès offert (champ « free ») à
//     Navlog Maker, au SOP Trainer ou aux deux ; l'autre outil reste
//     payable (abonnement ou achat) ; pour un temps (« freeUntil », élève qui
//     paie en espèces) ou sans fin ; une fois la date passée, le compte est
//     traité comme un abonnement terminé ;
//   - créés par un abonnement PayPal (Subscriptions) : Navlog Maker et
//     SOP Trainer tant que l'abonnement est payé (champ « paid ») ;
//   - créés par l'achat du SOP Trainer (SopPurchases, champ « sop ») :
//     SOP Trainer à vie, Navlog Maker seulement avec un abonnement.
// Anciens comptes de l'admin, sans « free » (ni « paid » ni « sop ») : les deux.
// Mot de passe : password_hash ; les anciens comptes (empreinte HMAC du
// temps où seul le mot de passe était demandé) sont convertis à la
// première connexion. Après connexion, la page garde un jeton signé
// (30 jours) au lieu du mot de passe ; changer le mot de passe les annule.
// Fichier : _app/var/data/students.json (jamais touché par le déploiement).
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

final class StudentAccounts
{
    public const MIN_LENGTH = 4;            // mot de passe donné par l'instructeur
    public const MIN_LENGTH_SELF = 8;       // mot de passe choisi par l'élève (abonnement, réinitialisation)
    public const MAX_LENGTH = 64;
    public const TOKEN_DAYS = 30;
    public const FREE = ['both', 'navlog', 'sop'];   // accès offert dans l'admin
    // Numéros d'élève de l'école, seuls à pouvoir s'inscrire eux-mêmes (l'admin crée ce qu'il veut) :
    // promo 23 à 27, batch 1 à 6, élève 00 à 50 (23100-23150, 23200-23250 … 27600-27650) ;
    // université : U + année d'entrée 22 à 27 + 3 chiffres (U24010)
    private const SIGNUP_PATTERN = '/^(?:2[3-7][1-6](?:[0-4]\d|50)|U2[2-7]\d{3})$/';
    // Empreinte bcrypt fixe (même coût que password_hash par défaut) pour les numéros inconnus
    private const DUMMY_HASH = '$2y$12$Gq10P6oKyEPYzdcJxHwMPOCqG1bEb.WUUR/wI8UiCXZBXiwnV.hQq';

    private string $file;
    private string $keyFile;

    public function __construct(string $varDir)
    {
        $this->file = $varDir . '/data/students.json';
        $this->keyFile = $varDir . '/student.key';
    }

    /** Liste pour l'admin (sans mot de passe ni jeton), triée par numéro. */
    public function all(): array
    {
        $list = array_map(static fn($s) => array_filter([
            'student' => $s['student'],
            'updated' => $s['updated'],
            'email' => $s['email'] ?? null,
            'paid' => isset($s['paid'])
                ? array_intersect_key($s['paid'], array_flip(['status', 'nextBilling', 'paidUntil', 'created', 'plan', 'trial', 'trialEnds']))
                    + ['provider' => Payments::isStripe((string)($s['paid']['subscriptionId'] ?? '')) ? 'stripe' : 'paypal'] : null,
            'mustChange' => self::mustChange($s) ? true : null,
            'free' => self::offered($s),
            'freeUntil' => $s['freeUntil'] ?? null,
            'sop' => isset($s['sop']) ? array_intersect_key($s['sop'], array_flip(['status', 'paidAt', 'by', 'amount', 'currency'])) : null,
            'codeUsed' => $s['navlogCode']['usedAt'] ?? null,
            'codeCheck' => $s['codeCheck']['deadline'] ?? null,
            'codeChanged' => $s['codeChanged'] ?? null,
        ], static fn($v) => $v !== null), $this->read());
        usort($list, static fn($a, $b) => strnatcmp($a['student'], $b['student']));
        return $list;
    }

    /** Comptes complets (e-mails programmés) : jamais renvoyés tels quels à une page. */
    public function records(): array
    {
        return $this->read();
    }

    public function get(string $student): ?array
    {
        foreach ($this->read() as $s) {
            if ($s['student'] === strtoupper(trim($student))) return $s;
        }
        return null;
    }

    /** Bon numéro + bon mot de passe ? (ancien compte : converti en password_hash) */
    public function verify(string $student, string $password): bool
    {
        $password = trim($password);
        $s = $this->get($student);
        if ($s === null || $password === '') {
            password_verify($password, self::DUMMY_HASH);    // même durée qu'un vrai essai : le numéro inconnu ne se voit pas
            return false;
        }
        if (isset($s['hash'])) {
            return password_verify($password, $s['hash']);
        }
        if (!isset($s['fingerprint']) || !hash_equals($s['fingerprint'], hash_hmac('sha256', $password, $this->key()))) {
            return false;
        }
        $this->update($s['student'], static function (array $r) use ($password): array {
            unset($r['fingerprint']);
            return ['hash' => password_hash($password, PASSWORD_DEFAULT)] + $r;
        });
        return true;
    }

    /**
     * Crée ou remplace le mot de passe d'un élève (admin : un nouveau compte est illimité,
     * un abonné garde son abonnement). Les jetons de connexion déjà donnés sont annulés.
     * $own : choisi par l'élève lui-même ; sinon (admin) il devra le changer à sa prochaine connexion.
     * @throws \InvalidArgumentException message affiché
     */
    public function set(string $student, string $password, ?\DateTimeImmutable $at = null, int $minLength = self::MIN_LENGTH, bool $own = false): void
    {
        $student = self::number($student);
        $hash = password_hash(self::password($password, $minLength), PASSWORD_DEFAULT);
        $now = self::iso($at);
        $this->transaction(static function (array $list) use ($student, $hash, $now, $own): array {
            foreach ($list as &$s) {
                if ($s['student'] === $student) {
                    unset($s['fingerprint'], $s['reset'], $s['ownPassword']);
                    $s = ['hash' => $hash, 'updated' => $now, 'ver' => ($s['ver'] ?? 0) + 1] + ($own ? ['ownPassword' => $now] : []) + $s;
                    return $list;
                }
            }
            $list[] = ['student' => $student, 'hash' => $hash, 'updated' => $now, 'ver' => 1] + ($own ? ['ownPassword' => $now] : []);
            return $list;
        });
    }

    /**
     * Mot de passe choisi par l'élève, depuis Navlog Maker ou SOP Trainer : « My account » (ancien mot de passe demandé),
     * ou première connexion d'un compte offert (sans l'ancien ; e-mail demandé s'il n'y en a pas). Jetons annulés.
     * @throws FieldException champ à signaler + message affiché
     */
    public function choosePassword(array $account, string $current, string $password, string $email): void
    {
        $student = $account['student'];
        $forced = self::mustChange($account);
        if (!$forced && !$this->verify($student, $current)) {
            throw new FieldException('current', 'Your current password is wrong.');
        }
        $email = trim($email);
        $addEmail = empty($account['email']) && ($forced || $email !== '');
        if ($addEmail && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120)) {
            throw new FieldException('email', 'Enter a valid email address.');
        }
        if ($addEmail && $this->emailTaken($email, $student)) {
            throw new FieldException('email', 'This email address is already used by another account.');
        }
        try {
            $this->set($student, $password, null, self::MIN_LENGTH_SELF, true);
        } catch (\InvalidArgumentException $e) {
            throw new FieldException('password', $e->getMessage());
        }
        if ($addEmail) {
            // E-mail donné : « mot de passe oublié » possible, et les astuces arrivent le lendemain
            $this->update($student, static function (array $r) use ($email): array {
                $r['email'] = $email;
                if (!isset($r['mail']['tips'])) $r['mail']['tipsAfter'] ??= self::iso(new \DateTimeImmutable('+1 day'));
                return $r;
            });
        }
    }

    /** Compte créé (ou mot de passe donné) dans l'admin : l'élève doit d'abord choisir son propre mot de passe. */
    public static function mustChange(array $s): bool
    {
        return self::offered($s) !== null && empty($s['ownPassword']);
    }

    /** Accès offert dans l'admin : both | navlog | sop ; null pour un compte payant (abonnement, achat) ou une offre finie. */
    public static function offered(array $s, ?\DateTimeImmutable $now = null): ?string
    {
        if (isset($s['freeUntil']) && new \DateTimeImmutable($s['freeUntil']) <= ($now ?? new \DateTimeImmutable())) return null;
        if (in_array($s['free'] ?? null, self::FREE, true)) return $s['free'];
        return !isset($s['paid']) && !isset($s['sop']) ? 'both' : null;    // ancien compte de la classe
    }

    /** Les deux outils offerts (compte de la classe). */
    public static function unlimited(array $s): bool
    {
        return self::offered($s) === 'both';
    }

    public static function freeNavlog(array $s, ?\DateTimeImmutable $now = null): bool
    {
        return in_array(self::offered($s, $now), ['both', 'navlog'], true);
    }

    public static function freeSop(array $s, ?\DateTimeImmutable $now = null): bool
    {
        return in_array(self::offered($s, $now), ['both', 'sop'], true);
    }

    /** Compte offert dans l'admin, même si l'offre pour un temps est finie (donc jamais une inscription abandonnée). */
    public static function wasOffered(array $s): bool
    {
        return isset($s['free']) || self::offered($s) !== null;
    }

    /** Accès offert changé dans l'admin (l'abonnement ou l'achat déjà payés restent). */
    public function setOffered(string $student, string $free): void
    {
        if (!in_array($free, self::FREE, true)) throw new \InvalidArgumentException('Choose Navlog Maker, SOP Trainer or both.');
        if (!$this->update(trim($student), static function (array $r) use ($free): array {
            $r['free'] = $free;
            return $r;
        })) throw new \InvalidArgumentException('Unknown student code.');
    }

    /** Fin de l'accès offert : dans $months mois à partir d'aujourd'hui, ou sans fin ($months = 0). */
    public function setOfferedUntil(string $student, int $months, ?\DateTimeImmutable $now = null): void
    {
        if ($months < 0 || $months > 24) throw new \InvalidArgumentException('Give 0 to 24 months.');
        $s = $this->get($student) ?? throw new \InvalidArgumentException('Unknown student code.');
        if (!self::wasOffered($s)) throw new \InvalidArgumentException('This account pays for its access: use Make unlimited first.');
        $until = $months === 0 ? null : self::iso(($now ?? new \DateTimeImmutable())->modify("+$months month"));
        $free = $s['free'] ?? 'both';                           // ancien compte de la classe : « both » écrit
        $this->update($s['student'], static function (array $r) use ($until, $free): array {
            unset($r['freeUntil']);
            return ['free' => $free] + ($until === null ? [] : ['freeUntil' => $until]) + $r;
        });
    }

    // ----- Profil : ce qui ne change pas d'un vol à l'autre, retrouvé sur tous les appareils -----

    public const PROFILE_KEYS = ['callsignOut', 'callsignIn', 'pilotKg', 'instructorKg', 'baggageKg', 'wingLockersKg', 'signature', 'signatureImage'];

    /**
     * Dernières valeurs saisies par l'élève (texte brut : contrôlées comme le reste à la création des PDF). Champs inconnus ignorés.
     * signatureImage : signature dessinée, gardée seulement si c'est un petit PNG (data URL).
     */
    public function setProfile(string $student, array $profile): array
    {
        $clean = [];
        foreach (self::PROFILE_KEYS as $k) {
            $v = $profile[$k] ?? '';
            if ($k === 'signatureImage') {
                $png = InputParser::pngDataUrl($v);
                $clean[$k] = $png ? "data:image/png;base64,$png" : '';
                continue;
            }
            $v = is_string($v) || is_int($v) || is_float($v) ? trim((string)$v) : '';
            $clean[$k] = mb_strlen($v) <= 40 && !preg_match('/[\x00-\x1F\x7F]/', $v) ? $v : '';
        }
        $this->update($student, static function (array $r) use ($clean): array {
            $r['profile'] = $clean;
            return $r;
        });
        return $clean;
    }

    // ----- Vrai numéro d'élève demandé dans l'admin (compte suspect) -----

    /** Demande en cours : { deadline, overdue } ; après la date, l'élève ne peut plus rien faire d'autre que donner son numéro. */
    public static function codeCheck(array $s, ?\DateTimeImmutable $now = null): ?array
    {
        $deadline = $s['codeCheck']['deadline'] ?? null;
        if ($deadline === null) return null;
        return ['deadline' => $deadline, 'overdue' => new \DateTimeImmutable($deadline) <= ($now ?? new \DateTimeImmutable())];
    }

    /** Demande (ou annule, $days = 0) le vrai numéro, à donner sous $days jours (7 au moins : conditions de vente, article 7). */
    public function askCode(string $student, int $days, ?\DateTimeImmutable $now = null): void
    {
        if ($days !== 0 && ($days < 7 || $days > 60)) throw new \InvalidArgumentException('Give 7 to 60 days.');
        $now ??= new \DateTimeImmutable();
        if (!$this->update(trim($student), static function (array $r) use ($days, $now): array {
            unset($r['codeCheck']);
            return $days === 0 ? $r : ['codeCheck' => ['asked' => self::iso($now), 'deadline' => self::iso($now->modify("+$days days"))]] + $r;
        })) throw new \InvalidArgumentException('Unknown student code.');
    }

    /**
     * Vrai numéro donné par l'élève : le compte passe sous ce numéro, avec ses vols (Flights) et sa progression SOP (Progress).
     * PayPal garde l'ancien numéro (custom_id) : retenu dans paid / sop pour relire l'abonnement ou l'achat.
     * Le journal d'activité garde l'ancien numéro.
     * @throws \InvalidArgumentException message affiché
     */
    public function changeCode(string $old, string $new, ?\DateTimeImmutable $at = null): void
    {
        $new = self::signupNumber($new);
        if ($new === $old) throw new \InvalidArgumentException('This is already the student code of this account. If it really is yours, write to contact@berthiernicolas.fr.');
        $now = self::iso($at);
        $error = null;
        $this->transaction(static function (array $list) use ($old, $new, $now, &$error): array {
            $i = null;
            foreach ($list as $k => $s) {
                if ($s['student'] === $new) {
                    $error = 'This student code already has an account. Check it, or write to contact@berthiernicolas.fr.';
                    return $list;
                }
                if ($s['student'] === $old) $i = $k;
            }
            if ($i === null || !isset($list[$i]['codeCheck'])) {
                $error = 'Your student code cannot be changed here.';
                return $list;
            }
            $r = $list[$i];
            foreach (['paid', 'sop'] as $k) {
                if (isset($r[$k])) $r[$k]['customId'] ??= $old;
            }
            unset($r['codeCheck']);
            $r['codeChanged'] = ['from' => $old, 'at' => $now];
            $r['student'] = $new;
            $list[$i] = $r;
            return $list;
        });
        if ($error !== null) throw new \InvalidArgumentException($error);
        $data = dirname($this->file);
        foreach (['flights', 'sop/progress'] as $sub) {
            if (!is_file("$data/$sub/$old.json")) continue;
            @unlink("$data/$sub/$new.json");                  // reste d'un compte supprimé : jamais lu
            rename("$data/$sub/$old.json", "$data/$sub/$new.json");
            @unlink("$data/$sub/$old.json.lock");
        }
    }

    /** Modifie un compte existant (fonction : enregistrement -> enregistrement). */
    public function update(string $student, callable $change): bool
    {
        $found = false;
        $this->transaction(static function (array $list) use ($student, $change, &$found): array {
            foreach ($list as &$s) {
                if ($s['student'] === $student) {
                    $s = $change($s);
                    $found = true;
                }
            }
            return $list;
        });
        return $found;
    }

    /** Ajoute ou remplace un compte complet (abonnement), sous verrou ; $accept décide d'après l'existant. */
    public function put(array $record, callable $accept): bool
    {
        $ok = false;
        $this->transaction(static function (array $list) use ($record, $accept, &$ok): array {
            $old = null;
            foreach ($list as $s) {
                if ($s['student'] === $record['student']) $old = $s;
            }
            if (!$accept($old)) return $list;
            $ok = true;
            $list = array_values(array_filter($list, static fn($s) => $s['student'] !== $record['student']));
            $list[] = $record;
            return $list;
        });
        return $ok;
    }

    public function delete(string $student): bool
    {
        $done = false;
        $this->transaction(static function (array $list) use ($student, &$done): array {
            $kept = array_values(array_filter($list, static fn($s) => $s['student'] !== $student));
            $done = count($kept) !== count($list);
            return $kept;
        });
        return $done;
    }

    /** Navlog Maker utilisable maintenant ? Offert, ou abonnement payé jusqu'à une date à venir (l'achat du SOP Trainer ne suffit pas). */
    public static function isActive(array $s, ?\DateTimeImmutable $now = null): bool
    {
        return self::freeNavlog($s, $now) || self::paidNow($s, $now);
    }

    /** SOP Trainer utilisable ? Offert, abonnement Navlog Maker en cours (inclus), ou SOP Trainer acheté (à vie). */
    public static function sopAccess(array $s, ?\DateTimeImmutable $now = null): bool
    {
        return self::freeSop($s, $now) || self::paidNow($s, $now) || ($s['sop']['status'] ?? '') === 'paid';
    }

    /** Abonnement payé jusqu'à une date à venir. */
    private static function paidNow(array $s, ?\DateTimeImmutable $now): bool
    {
        $until = $s['paid']['paidUntil'] ?? null;
        return $until !== null && new \DateTimeImmutable($until) > ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }

    /**
     * Code de réduction personnel de l'acheteur du SOP Trainer (premier mois de Navlog Maker à moitié prix) :
     * calculé à partir de la clé secrète, jamais enregistré. « SOP-XXXX-XXXX », sans lettres ambiguës.
     */
    public function sopCode(string $student): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $raw = hash_hmac('sha256', 'sop-navlog-code:' . trim($student), $this->key(), true);
        $code = '';
        for ($i = 0; $i < 8; $i++) $code .= $alphabet[ord($raw[$i]) % strlen($alphabet)];
        return 'SOP-' . substr($code, 0, 4) . '-' . substr($code, 4);
    }

    /** Code tapé par l'élève = son code ? (majuscules, espaces et tirets ignorés) */
    public function sopCodeMatches(string $student, string $typed): bool
    {
        $clean = static fn(string $c): string => preg_replace('/[^A-Z0-9]/', '', strtoupper($c));
        return $clean($typed) !== '' && hash_equals($clean($this->sopCode($student)), $clean($typed));
    }

    // ----- Jeton de connexion : gardé par la page à la place du mot de passe -----

    /** @param float $days durée : 30 jours (« Keep me signed in »), sinon une demi-journée (PC partagé) */
    public function token(string $student, ?\DateTimeImmutable $now = null, float $days = self::TOKEN_DAYS): string
    {
        $s = $this->get($student);
        $exp = ($now ?? new \DateTimeImmutable())->getTimestamp() + (int)round($days * 86400);
        $payload = self::b64(json_encode([$student, (int)($s['ver'] ?? 0), $exp]));
        return $payload . '.' . self::b64(hash_hmac('sha256', $payload, $this->key(), true));
    }

    /** Numéro d'élève d'un jeton valide (signature, date, mot de passe inchangé), sinon null. */
    public function studentForToken(string $token, ?\DateTimeImmutable $now = null): ?string
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 2 || !hash_equals(self::b64(hash_hmac('sha256', $parts[0], $this->key(), true)), $parts[1])) {
            return null;
        }
        $data = json_decode((string)base64_decode(strtr($parts[0], '-_', '+/')), true);
        if (!is_array($data) || count($data) !== 3 || ($data[2] ?? 0) < ($now ?? new \DateTimeImmutable())->getTimestamp()) {
            return null;
        }
        $s = $this->get((string)$data[0]);
        return $s !== null && (int)($s['ver'] ?? 0) === $data[1] ? $s['student'] : null;
    }

    // ----- Contrôles -----

    /** Numéro d'élève : chiffres seulement (3 à 10), ou U + 5 chiffres (université), en majuscules. */
    public static function number(string $student): string
    {
        $student = strtoupper(trim($student));
        if (!preg_match('/^(?:\d{3,10}|U\d{5})$/', $student)) {
            throw new \InvalidArgumentException('The student code is 3 to 10 digits (e.g. 26201), or U and 5 digits for university students (e.g. U24010).');
        }
        return $student;
    }

    /** Numéro pour une inscription par l'élève (SIGNUP_PATTERN) ; le message ne dit rien des plages valables. */
    public static function signupNumber(string $student): string
    {
        $student = strtoupper(trim($student));
        if (!preg_match(self::SIGNUP_PATTERN, $student)) {
            throw new \InvalidArgumentException('This student code is not valid. Enter the code given to you by the school.');
        }
        return $student;
    }

    /**
     * E-mail déjà donné par un autre compte ? Majuscules et « +étiquette » ignorées (prenom+2@… = prenom@…).
     * Une inscription jamais payée (paiement abandonné, aucun essai, SOP Trainer pas payé) ne compte pas.
     */
    public function emailTaken(string $email, string $exceptStudent): bool
    {
        $key = self::emailKey($email);
        foreach ($this->read() as $s) {
            if ($s['student'] === $exceptStudent || empty($s['email'])) continue;
            $subNeverPaid = !isset($s['paid']) || (($s['paid']['status'] ?? '') === 'pending' && ($s['paid']['paidUntil'] ?? null) === null && empty($s['trialUsed']));
            $sopNeverPaid = !isset($s['sop']) || in_array($s['sop']['status'] ?? '', ['pending', 'cancelled', 'mismatch'], true);
            $neverPaid = !self::wasOffered($s) && $subNeverPaid && $sopNeverPaid;
            if (!$neverPaid && self::emailKey((string)$s['email']) === $key) return true;
        }
        return false;
    }

    private static function emailKey(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', strtolower(trim($email)), 2), 2, '');
        return preg_replace('/\+.*$/', '', $local) . '@' . $domain;
    }

    public static function password(string $password, int $minLength = self::MIN_LENGTH): string
    {
        $password = trim($password);
        $len = mb_strlen($password);
        if ($len < $minLength || $len > self::MAX_LENGTH || preg_match('/[\x00-\x1F\x7F]/', $password)) {
            throw new \InvalidArgumentException(sprintf('The password needs %d to %d characters.', $minLength, self::MAX_LENGTH));
        }
        return $password;
    }

    public static function iso(?\DateTimeImmutable $at = null): string
    {
        return ($at ?? new \DateTimeImmutable('now'))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    // ----- Fichier -----

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /** Clé secrète créée au premier usage, gardée hors des données (fichier lisible du seul serveur). */
    private function key(): string
    {
        $key = is_file($this->keyFile) ? trim((string)file_get_contents($this->keyFile)) : '';
        if (strlen($key) === 64) return $key;
        $dir = dirname($this->keyFile);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the var folder');
        }
        $key = bin2hex(random_bytes(32));
        if (@file_put_contents($this->keyFile, $key, LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write the student key');
        }
        @chmod($this->keyFile, 0600);
        return $key;
    }

    private function read(): array
    {
        if (!is_file($this->file)) return [];
        $data = json_decode((string)file_get_contents($this->file), true);
        return is_array($data['students'] ?? null) ? $data['students'] : [];
    }

    /** Lecture + modification + écriture sous verrou (deux requêtes en même temps ne s'écrasent pas). */
    private function transaction(callable $change): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the data folder');
        }
        $lock = fopen("$dir/.students.lock", 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException('Cannot lock students.json');
        }
        try {
            $list = array_values($change($this->read()));
            $tmp = "$dir/.students." . bin2hex(random_bytes(4)) . '.tmp';
            $json = json_encode(['students' => $list], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if (file_put_contents($tmp, $json . "\n") === false || !rename($tmp, $this->file)) {
                @unlink($tmp);
                throw new \RuntimeException('Cannot write students.json');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
