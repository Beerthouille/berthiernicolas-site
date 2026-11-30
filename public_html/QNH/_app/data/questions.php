<?php
// Home page questions: several per track (ATPL, PPL, Retake); one is picked at random on each visit. English only.
// Questions de type examen, rédigées pour QNH : jamais tirées d'une banque officielle.
// La première de chaque liste a été relue par Nicolas (24 nov. 2026). Les autres, ajoutées le 24 nov. 2026 par Claude : À RELIRE.
// 021, 033, 070 et 090 (fin de la liste ATPL) : ajoutées le 30 nov. 2026 par Claude pour que chaque matière ait sa question : À RELIRE.
// 'answer' : index de la bonne réponse dans 'options' (0 = A).
declare(strict_types=1);

return [
    'atpl' => [
        [
            'code' => '031',
            'en' => [
                'subject' => 'Mass and balance',
                'q' => 'A 60,000 kg aircraft has its centre of gravity 20.00 m from the datum. 500 kg of cargo is moved from the forward hold (arm 10 m) to the aft hold (arm 30 m). Where is the new centre of gravity?',
                'options' => ['19.83 m', '20.33 m', '20.17 m', '40.00 m'],
                'why' => "The total mass does not change: only the moment moves, by 500 × (30 − 10) = 10,000 kg·m. Divide by the total mass: 10,000 / 60,000 ≈ 0.17 m, aft because the cargo moved aft. So 20.17 m. The trap: dividing by the 500 kg moved instead of the aircraft's 60,000 kg.",
            ],
            'answer' => 2,
        ],
        [
            'code' => '081',
            'en' => [
                'subject' => 'Principles of flight',
                'q' => 'An aircraft stalls at 100 kt in straight and level flight. At the same mass, what is its stall speed in a level turn with 60° of bank?',
                'options' => ['100 kt', '120 kt', '141 kt', '200 kt'],
                'why' => 'In a level turn the load factor is 1 / cos(bank): 1 / cos 60° = 2. Stall speed grows with the square root of the load factor: 100 × √2 ≈ 141 kt. The trap: multiplying by the load factor itself (200 kt) instead of its square root.',
            ],
            'answer' => 2,
        ],
        [
            'code' => '061',
            'en' => [
                'subject' => 'General navigation',
                'q' => 'After 60 NM you find yourself 4 NM left of track, with 60 NM still to go. Which heading change takes you directly to the destination?',
                'options' => ['4° right', '8° right', '8° left', '12° right'],
                'why' => 'One-in-sixty rule. Track error: 4 NM off after 60 NM = 4°. Closing angle: 4 NM to recover over the 60 NM left = 4°. Turn right by the sum, 8°. The trap: correcting only the track error, which makes you fly parallel to the track.',
            ],
            'answer' => 1,
        ],
        [
            'code' => '022',
            'en' => [
                'subject' => 'Instrumentation',
                'q' => 'The static port becomes blocked while you are climbing. What does the altimeter show from then on?',
                'options' => [
                    'The altitude at which the port became blocked',
                    'An altitude higher than the real one',
                    'The real altitude, with a delay',
                    'Zero',
                ],
                'why' => 'The altimeter only measures static pressure. Once the port is blocked, the pressure inside the case stays the same, so the needle freezes at the altitude where the blockage happened. As you keep climbing, it under-reads. The vertical speed indicator drops to zero for the same reason.',
            ],
            'answer' => 0,
        ],
        [
            'code' => '010',
            'en' => [
                'subject' => 'Air law',
                'q' => 'Which ICAO Annex deals with personnel licensing?',
                'options' => ['Annex 1', 'Annex 2', 'Annex 6', 'Annex 11'],
                'why' => 'Annex 1 is Personnel Licensing. Annex 2 is the Rules of the Air, Annex 6 the Operation of Aircraft and Annex 11 Air Traffic Services. These numbers come back again and again in 010: learn the main ones by heart.',
            ],
            'answer' => 0,
        ],
        [
            'code' => '021',
            'en' => [
                'subject' => 'Airframes, systems, electrics, powerplant',
                'q' => 'With a constant-speed propeller, you pull the propeller lever back to reduce RPM and leave the throttle where it is. What happens?',
                'options' => [
                    'The blade angle increases and the manifold pressure rises slightly',
                    'The blade angle decreases and the manifold pressure falls',
                    'The blade angle increases and the manifold pressure does not change',
                    'The blade angle does not change and the manifold pressure rises',
                ],
                'why' => 'The governor coarsens the blades so the propeller absorbs more torque and the engine slows down. At lower RPM the engine draws less air through the same throttle opening, so the pressure in the manifold rises a little. The trap: thinking the manifold pressure only depends on the throttle.',
            ],
            'answer' => 0,
        ],
        [
            'code' => '033',
            'en' => [
                'subject' => 'Flight planning',
                'q' => 'Trip fuel 4,000 kg, contingency 5 % of trip fuel, alternate fuel 1,200 kg, final reserve 1,000 kg, taxi fuel 200 kg. What is the minimum fuel on board at take-off?',
                'options' => ['6,200 kg', '6,400 kg', '6,600 kg', '6,800 kg'],
                'why' => 'Take-off fuel = trip 4,000 + contingency 200 + alternate 1,200 + final reserve 1,000 = 6,400 kg. The taxi fuel is burnt before take-off: adding it gives the block fuel, 6,600 kg, which is the trap.',
            ],
            'answer' => 1,
        ],
        [
            'code' => '070',
            'en' => [
                'subject' => 'Operational procedures',
                'q' => 'In the Global Reporting Format, a runway is reported with runway condition code 6. What does it mean?',
                'options' => ['The runway is dry', 'The runway is wet, braking good', 'The runway is contaminated, braking medium', 'The runway is icy, braking nil'],
                'why' => 'The runway condition code runs from 6 down to 0. 6 is a dry runway; 5 is good braking (for example wet, water 3 mm or less); 0 is less than poor (wet ice, water on compacted snow). The trap: reading 6 as the worst grade, like a hazard level.',
            ],
            'answer' => 0,
        ],
        [
            'code' => '090',
            'en' => [
                'subject' => 'Communications',
                'q' => 'Your radio fails completely during a VFR flight. Which transponder code do you select?',
                'options' => ['7500', '7600', '7700', '7000'],
                'why' => 'Squawk 7600 for a radio communication failure. 7500 is unlawful interference, 7700 is emergency, and 7000 is the European VFR conspicuity code you squawk when no code has been assigned. A memory aid: "75 taken alive, 76 radio fix, 77 going to heaven".',
            ],
            'answer' => 1,
        ],
    ],
    'ppl' => [
        [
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
        [
            'code' => '061',
            'en' => [
                'subject' => 'Navigation',
                'q' => 'Your true track is 090° and the magnetic variation is 5° W. What is your magnetic track?',
                'options' => ['085°', '090°', '095°', '275°'],
                'why' => '"Variation west, magnetic best": with a westerly variation you add it to go from true to magnetic. 090° + 5° = 095°. The trap: subtracting it, as you would with an easterly variation.',
            ],
            'answer' => 2,
        ],
        [
            'code' => '081',
            'en' => [
                'subject' => 'Principles of flight',
                'q' => 'What makes a wing stall?',
                'options' => [
                    'Flying below a fixed airspeed',
                    'Exceeding the critical angle of attack',
                    'A nose-high attitude',
                    'Too much engine power',
                ],
                'why' => 'A wing stalls when the airflow can no longer follow its upper surface, which happens beyond the critical angle of attack. The speed at which this happens changes with mass, load factor and configuration, and you can stall in any attitude. The trap: thinking a stall is only about speed.',
            ],
            'answer' => 1,
        ],
        [
            'code' => '032',
            'en' => [
                'subject' => 'Performance',
                'q' => 'Compared with a cold day at a sea-level aerodrome, what happens to your take-off run on a hot day at a high aerodrome?',
                'options' => [
                    'It gets longer',
                    'It gets shorter',
                    'It stays the same: only the runway length matters',
                    'It gets shorter, because thinner air gives less drag',
                ],
                'why' => 'Hot and high means a high density altitude: thinner air gives less lift at a given indicated speed, less engine power and less propeller thrust. You need a higher true airspeed to lift off and you accelerate more slowly, so the run gets longer.',
            ],
            'answer' => 0,
        ],
        [
            'code' => '040',
            'en' => [
                'subject' => 'Human performance',
                'q' => 'Why is hypoxia so dangerous for a pilot?',
                'options' => [
                    'It causes sharp pain in the ears',
                    'It brings a feeling of well-being while judgement gets worse',
                    'It makes you suddenly hungry',
                    'It improves night vision',
                ],
                'why' => 'Hypoxia often brings euphoria: you feel fine while your judgement, attention and coordination degrade, so you do not notice it. Night vision is one of the first things to suffer. Ear pain comes from pressure changes (barotrauma), not from a lack of oxygen.',
            ],
            'answer' => 1,
        ],
    ],
    'retake' => [
        [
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
        [
            'code' => '050',
            'en' => [
                'subject' => 'Meteorology, altimetry',
                'q' => 'The air is much colder than ISA. With the altimeter set to the local QNH, it reads 5,000 ft. Your true altitude is:',
                'options' => [
                    'Lower than 5,000 ft',
                    'Higher than 5,000 ft',
                    'Exactly 5,000 ft, since the QNH is correct',
                    'It depends on the wind',
                ],
                'why' => 'Cold air is denser, so the pressure levels are closer together than in the standard atmosphere. The altimeter assumes ISA and over-reads: you are lower than it shows. "From hot to cold, look out below." The trap: thinking a correct QNH fixes everything; it does not correct for temperature.',
            ],
            'answer' => 0,
        ],
        [
            'code' => '062',
            'en' => [
                'subject' => 'Radio navigation',
                'q' => 'You are on the 090 radial of a VOR. What is your magnetic bearing to the station?',
                'options' => ['090°', '270°', '180°', 'It depends on your heading'],
                'why' => 'A radial is a magnetic bearing FROM the station. On the 090 radial you are east of the station, so to fly to it you need 270°. Your heading does not change which radial you are on. The trap: reading the radial as the course to the station.',
            ],
            'answer' => 1,
        ],
        [
            'code' => '031',
            'en' => [
                'subject' => 'Mass and balance',
                'q' => 'During the flight, fuel is used from a tank located aft of the centre of gravity. How does the centre of gravity move?',
                'options' => [
                    'Forward',
                    'Aft',
                    'It does not move',
                    'Only the mass changes, never the centre of gravity',
                ],
                'why' => 'Removing mass behind the centre of gravity takes away an aft moment, so the centre of gravity moves forward. Remove it in front, and it moves aft. The trap: thinking that burning fuel only changes the mass.',
            ],
            'answer' => 0,
        ],
        [
            'code' => '022',
            'en' => [
                'subject' => 'Instrumentation',
                'q' => 'The pitot tube and its drain hole are blocked, the static port is clear. What does the airspeed indicator do during a climb?',
                'options' => ['It over-reads', 'It under-reads', 'It drops to zero', 'It stays correct'],
                'why' => 'The pressure trapped in the pitot line stays the same while the static pressure drops as you climb. The difference grows, so the indicated speed increases: the airspeed indicator behaves like an altimeter and over-reads. In a descent it would under-read.',
            ],
            'answer' => 0,
        ],
    ],
];
