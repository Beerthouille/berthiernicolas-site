<?php
// =====================================================================
// Ce que la page reçoit pendant la saisie : la liste des branches à
// renseigner (De → À) et les alertes. Les calculs restent sur le serveur.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Web;

use Navlog\FlightPlanner;
use Navlog\NavCalculator;
use Navlog\RefData;
use Navlog\RouteBuilder;

final class PlanService
{
    public function __construct(private readonly RefData $ref, private readonly InputParser $parser)
    {
    }

    /** Entrée du FlightPlanner + erreurs de saisie (branches hors route ignorées). @return array{0: array, 1: array<string, string>} */
    public function parse(array $body): array
    {
        [$input, $errors] = $this->parser->parse($body);
        return [$input, $this->routeErrors($input, $errors)];
    }

    public function check(array $body): array
    {
        [$input, $errors] = $this->parser->parse($body);
        $errors = $this->routeErrors($input, $errors);
        $routes = $this->routes($input);
        $alerts = [];
        $phases = [];
        $summary = ['outbound' => null, 'inbound' => null];
        $canPlan = $input['registration'] !== '' && $input['pilotKg'] !== null && $routes['outbound'] !== null;
        if ($canPlan) {
            $plan = (new FlightPlanner($this->ref))->plan($input);
            $alerts = $plan['alerts'];
            foreach (['outbound', 'inbound'] as $dir) {
                foreach ($plan[$dir]['legs'] ?? [] as $n => $leg) {
                    $phases[$dir][$n] = $leg['phase'];
                }
                if ($plan[$dir] !== null) {
                    $summary[$dir] = self::summary($plan[$dir], $plan['massBalance'][$dir]);
                }
            }
        }

        return [
            'legs' => [
                'outbound' => $this->legList($routes['outbound'], $phases['outbound'] ?? []),
                'inbound' => $this->legList($routes['inbound'], $phases['inbound'] ?? []),
            ],
            'summary' => $summary,
            'alerts' => $alerts,
            'errors' => $errors,
            'inboundNeeded' => $input['inbound'] !== null,
            'ready' => $errors === [] && $canPlan,
        ];
    }

    /** @return array{outbound: ?array, inbound: ?array} */
    private function routes(array $input): array
    {
        $builder = new RouteBuilder($this->ref);
        $routes = [];
        foreach (['outbound', 'inbound'] as $dir) {
            $nav = $input[$dir];
            $routes[$dir] = ($nav === null || $nav['trip']['departure'] === '' || $nav['trip']['arrival'] === '')
                ? null
                : $builder->buildNav($nav['trip'], $nav['alternate']);
        }
        return $routes;
    }

    /** Seules les branches de la route comptent ; chaque branche affichée doit être renseignée. */
    private function routeErrors(array $input, array $errors): array
    {
        foreach ($this->routes($input) as $dir => $route) {
            if ($route === null) continue;
            $legCount = $route['totalLegs'];
            foreach (array_keys($errors) as $k) {
                if (preg_match("/^$dir\\.legs\\.(\\d+)\\./", $k, $m) && (int)$m[1] > $legCount) {
                    unset($errors[$k]);
                }
            }
            for ($n = 1; $n <= $legCount; $n++) {
                if (!isset($input[$dir]['legs'][$n])) {
                    $errors["$dir.legs.$n.altitude"] = 'Required';
                }
            }
        }
        return $errors;
    }

    /**
     * Résumé affiché pendant la saisie (panneau « Flight summary ») : trajet jusqu'à destination,
     * carburant, masse au décollage et centrage. null là où il manque une saisie.
     */
    private static function summary(array $nav, ?array $mb): array
    {
        $altStart = $nav['route']['altStart'] ?? PHP_INT_MAX;
        $dist = 0.0;
        $time = 0.0;
        foreach ($nav['legs'] as $n => $leg) {
            if ($n >= $altStart) continue;
            $dist = $leg['dist'] === null || $dist === null ? null : $dist + $leg['dist'];
            $time = $leg['ete'] === null || $time === null ? null : $time + $leg['ete'];
        }
        $f = $nav['fuelPlan'];
        return [
            'distNm' => $dist === null ? null : round($dist),
            'timeMin' => $time === null ? null : round($time),
            'tripL' => round($f['tripL'], 1),
            'requiredL' => round($f['requiredL'], 1),
            'onBoardL' => $nav['fuelOnBoardL'] === null ? null : round($nav['fuelOnBoardL'], 1),
            'fuelOk' => $f['sufficient'],
            'tom' => $mb === null ? null : round($mb['takeoff']['mass'], 1),
            'mtow' => $mb['mtow'] ?? null,
            'unit' => $mb['massUnit'] ?? null,
            'massOk' => $mb === null ? null : !$mb['takeoff']['overMtow'] && !($mb['landing']['overMtow'] ?? false),
            'cgOk' => $mb === null ? null : !$mb['takeoff']['cgOut'] && !($mb['landing']['cgOut'] ?? false),
        ];
    }

    private function legList(?array $route, array $phases): ?array
    {
        if ($route === null) {
            return null;
        }
        $legs = [];
        $w = $route['waypoints'];
        $mc = (new NavCalculator($this->ref))->magneticCourses($route);
        $sheets = NavCalculator::sheets($route);
        $sheetOf = static function (int $n) use ($sheets): ?int {
            if (count($sheets) < 2) return null;                   // une seule feuille : pas de numéro
            foreach ($sheets as $i => [$first, $last]) if ($n >= $first && $n <= $last) return $i + 1;
            return null;
        };
        for ($n = 1; $n <= $route['totalLegs']; $n++) {
            $legs[] = [
                'n' => $n,
                'from' => $w[$n - 1],
                'to' => $w[$n],
                'mc' => $mc[$n] ?? null,                           // route magnétique (règle semi-circulaire)
                'alternate' => $route['altStart'] !== null && $n >= $route['altStart'],
                'phase' => $phases[$n] ?? null,
                'sheet' => $sheetOf($n),                           // feuille nav de la branche si plusieurs
            ];
        }
        return $legs;
    }
}
