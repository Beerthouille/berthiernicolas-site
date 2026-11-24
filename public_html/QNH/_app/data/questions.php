<?php
// Home page question: one per track (PPL, ATPL, Retake), written by Nicolas. English only.
// Questions de type examen, rédigées pour QNH : jamais tirées d'une banque officielle.
// BROUILLON du 23 nov. 2026, rédigé par Claude : à relire et réécrire par Nicolas (voix, exactitude) avant mise en ligne.
// 'answer' : index de la bonne réponse dans 'options' (0 = A).
declare(strict_types=1);

return [
    'atpl' => [
        'code' => '031',
        'en' => [
            'subject' => 'Mass and balance',
            'q' => 'A 60,000 kg aircraft has its centre of gravity 20.00 m from the datum. 500 kg of cargo is moved from the forward hold (arm 10 m) to the aft hold (arm 30 m). Where is the new centre of gravity?',
            'options' => ['19.83 m', '20.33 m', '20.17 m', '40.00 m'],
            'why' => "The total mass does not change: only the moment moves, by 500 × (30 − 10) = 10,000 kg·m. Divide by the total mass: 10,000 / 60,000 ≈ 0.17 m, aft because the cargo moved aft. So 20.17 m. The trap: dividing by the 500 kg moved instead of the aircraft's 60,000 kg.",
        ],
        'answer' => 2,
    ],
    'ppl' => [
        'code' => '050',
        'en' => [
            'subject' => 'Meteorology, altimetry',
            'q' => 'Your altimeter is set to QNH. What does it read?',
            'options' => [
                'Your height above the aerodrome',
                'Your altitude above mean sea level',
                'Your flight level',
                'Your density altitude',
            ],
            'why' => "Set to QNH, the altimeter shows your altitude above mean sea level: the value you compare with charts and obstacles. On QFE you would read your height above the aerodrome; on 1013 hPa, your flight level. The trap: mixing up altitude and height.",
        ],
        'answer' => 1,
    ],
    'retake' => [
        'code' => '050',
        'en' => [
            'subject' => 'Meteorology, altimetry',
            'q' => 'You fly from an area of high pressure to an area of low pressure without changing your altimeter setting. Your altimeter still reads 3,000 ft. Your true altitude is:',
            'options' => [
                'Lower than 3,000 ft',
                'Higher than 3,000 ft',
                'Exactly 3,000 ft',
                'Impossible to tell without the temperature',
            ],
            'why' => "Towards low pressure, the pressure surfaces get lower. The altimeter follows its pressure surface, so you descend with it while still reading 3,000 ft: you are lower than you think. \"High to low, look out below.\" Temperature matters too, but it does not change the direction of the error here.",
        ],
        'answer' => 0,
    ],
];
