<?php
// Noms courts des tuiles (accueil) : \u{AD} = trait d'union discret, la coupure si la tuile est trop étroite.
// Matières enseignées. Codes ATPL : numérotation EASA.
declare(strict_types=1);

return [
    'atpl' => [
        ['010', ['Droit aérien', "Règles de l'air et organisation de l'aviation civile."], ['Air Law', 'Rules of the air and organisation of civil aviation.']],
        ['021', ['Cellules, systèmes, électricité, moteurs', "Structure et équipements de l'avion."], ['Airframes, Systems, Electrics, Powerplant', "The aircraft's structure and equipment.", "Air\u{AD}frames & Systems"]],
        ['022', ['Instrumentation', 'Instruments de bord, systèmes de commande et d\'affichage.'], ['Instrumentation', 'Flight deck instruments, control and display systems.', "Instru\u{AD}ments"]],
        ['031', ['Masse et centrage', 'Calculs de poids et de répartition des charges.'], ['Mass and Balance', 'Weight calculations and load distribution.']],
        ['032', ['Performance', 'Décollage, croisière et atterrissage.'], ['Performance', 'Take-off, cruise and landing performance.', "Perfor\u{AD}mance"]],
        ['033', ['Préparation et suivi du vol', 'Route, carburant et gestion du vol.'], ['Flight Planning and Monitoring', 'Route planning, fuel and flight management.', 'Flight Planning']],
        ['040', ['Facteurs humains', 'Capacités et limites physiologiques et psychologiques.'], ['Human Performance and Limitations', 'Physiological and psychological capabilities and limits.', "Human Perfor\u{AD}mance"]],
        ['050', ['Météorologie', "L'atmosphère, ses phénomènes et les cartes."], ['Meteorology', 'The atmosphere, weather phenomena and charts.', "Meteoro\u{AD}logy"]],
        ['061', ['Navigation générale', 'Cartes, temps et calculs de position.'], ['General Navigation', 'Charts, time and position calculations.', "General Navi\u{AD}gation"]],
        ['062', ['Radionavigation', 'VOR, DME, ILS, GPS et systèmes de positionnement.'], ['Radio Navigation', 'VOR, DME, ILS, GPS and positioning systems.', "Radio Navi\u{AD}gation"]],
        ['070', ['Procédures opérationnelles', 'Sécurité et gestion des opérations aériennes.'], ['Operational Procedures', 'Safety and management of flight operations.', "Opera\u{AD}tions"]],
        ['081', ['Principes du vol', "Aérodynamique, forces et stabilité de l'appareil."], ['Principles of Flight', 'Aerodynamics, forces and aircraft stability.']],
        ['090', ['Communications', 'Radiotéléphonie VFR et IFR.'], ['Communications', 'VFR and IFR radiotelephony.', 'Comms']],
    ],
    'ppl' => [
        ['01', ['Réglementation aérienne', "Lois de l'air et services de la circulation aérienne."], ['Air Law', 'Rules of the air and air traffic services.']],
        ['02', ['Communications', 'Procédures radio VFR.'], ['Communications', 'VFR radio procedures.']],
        ['03', ['Météorologie', 'Temps, vent, nuages et cartes météo.'], ['Meteorology', 'Weather, wind, clouds and weather charts.']],
        ['04', ['Performances humaines', 'Limites physiques et mentales du pilote.'], ['Human Performance', "The pilot's physical and mental limitations."]],
        ['05', ['Principes du vol', "Aérodynamique et forces sur l'avion."], ['Principles of Flight', 'Aerodynamics and forces acting on the aircraft.']],
        ['06', ["Connaissances générales de l'aéronef", 'Systèmes, cellule et moteurs.'], ['Aircraft General Knowledge', 'Systems, airframe and engines.']],
        ['07', ['Navigation', 'Calculs de route, cartes et orientation.'], ['Navigation', 'Route calculations, charts and orientation.']],
        ['08', ['Performances et préparation du vol', 'Masse, centrage et calcul de carburant.'], ['Flight Performance and Planning', 'Mass, balance and fuel calculations.']],
        ['09', ['Procédures opérationnelles', "Consignes de sécurité et utilisation de l'avion."], ['Operational Procedures', 'Safety instructions and aircraft handling.']],
    ],
];
