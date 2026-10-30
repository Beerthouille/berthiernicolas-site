# The fleet: PS28, P2008, P2002
id: fleet
summary: Speeds, fuel, masses, limits and engine checks of the three school aircraft.

## Key facts {#fleet-facts}
src: SoP2026 A4–M11, B4–C7, J4–J7, K21–M23, A225–J235 · Phase 1 TM p.24 · Phase 2 TM p.38
key: Take-off, all three types | Vr **55** · Vx **60** · Vy **65** kt
key: Approach, all three types | flaps 0° **70** · flaps T/O **65** · flaps full **60** kt
key: Va (manoeuvring) | PS28 **88** · P2008 **98** · P2002 **96** kt
key: Best glide | PS28 **60** · P2008 **71** · P2002 **69** kt
key: Taxi | **20** kt GS
key: Usable fuel | PS28 **114 L** · P2008 **124 L** · P2002 **100 L**
key: Nav log fuel flows | cruise **18** · climb **23** · descent **12** L/h
key: Solo crosswind | PS28 **10 kt** · P2008 **10 kt** · P2002 **12 kt**
key: Solo minima | visibility **7000 m**, ceiling **2500 ft**; no flight at 35 °C or more
key: Minimum oil temperature | PS28 **80 °C** · P2008 and P2002 **75 °C**

## The three aircraft
src: SoP2026 A4–A7 · Phase 1 TM p.15
The school flies three single-engine piston types. The ICAO type designator is the one you write in the flight plan.
| Aircraft | ICAO type (flight plan) | Common name |
| PS28 Cruiser | CRUZ | Cruiser |
| Tecnam P2008 | P208 | P2008 |
| Tecnam P2002 | SIRA | Sierra |
check: fleet-type-p2008, fleet-type-ps28

## Speeds
src: SoP2026 A4–M7, L9–M11
| Speed (kt) | PS28 | P2008 | P2002 |
| Vr (rotation) | 55 | 55 | 55 |
| Vx (initial climb) | 60 | 60 | 60 |
| Vy (climb after take-off) | 65 | 65 | 65 |
| Approach, flaps 0° | 70 | 70 | 70 |
| Approach, flaps T/O | 65 | 65 | 65 |
| Approach, flaps full | 60 | 60 | 60 |
| Vstall, flaps full / clean | 31 / 37 | 40 / 48 | 30 / 40 |
| Va (manoeuvring) | 88 | 98 | 96 |
| Best glide | 60 | 71 | 69 |
| Taxi | 20 GS | 20 GS | 20 GS |
> The take-off and approach speeds are the same on the three types: 55 / 60 / 65 to take off, 70 / 65 / 60 on approach. Va and the best glide speed differ.
check: fleet-vr, fleet-va-p2008, fleet-glide-p2002

## Fuel, mass and endurance
src: SoP2026 B4–C7, H320–I323, I226–J229 · Phase 2 TM p.38
| | PS28 | P2008 | P2002 |
| Fuel flow (SOP) | 19 L/h | 19 L/h | 18 L/h |
| Usable fuel tanks | 114 L | 124 L | 100 L |
| Fuel endurance | 5 h 30 | 5 h | 5 h |
| MTOW | 600 kg | 650 kg | 620 kg |
For the navigation log, the general planning figures are:
| Phase of flight | Fuel flow | Per minute |
| Cruise | **18 L/h** | 0.3 L/min |
| Climb | **23 L/h** | 0.4 L/min |
| Descent | **12 L/h** | 0.2 L/min |
Fuel is calculated in **litres**, mass and balance in **kilograms**.
check: fleet-tank-p2008, fleet-mtow-ps28, fleet-plan-ff

## Wind limits and weather minima
src: Phase 1 TM p.24, p.56 · SoP2026 J4–J7, K21–M23
### Wind
| Max crosswind | FI (dual) | Solo |
| PS28 Cruiser | 12 kt | 10 kt |
| P2008 | 15 kt | 10 kt |
| P2002 | 18 kt, gusts 20 kt | 12 kt |
Maximum headwind: **PS28 Cruiser 24 kt dual / 20 kt solo**; no headwind limit for the P2008 and P2002.

For phase 1 operations with the P2008, a maximum headwind component of **30 kt** is recommended.
### Weather minima
| Minima | FI (dual) | Solo |
| Visibility | 5000 m | 7000 m |
| Ceiling (BKN/OVC) | 1500 ft* | 2500 ft |
| Temperature | ≥ 35 °C at FI discretion | no flight at 35 °C or more |
> *Dual: take-offs and landings are permitted with a 1000 ft ceiling (BKN/OVC) and a favourable TAF (improving trend: higher ceiling, no precipitation, better visibility).
check: fleet-xw-solo-p2002, fleet-headwind, fleet-min-ceil

## Before flight: walk-around and engine {#fleet-engine-and-walk-around-checks}
src: SoP2026 A225–J235
- **Oil level:** open the engine cowling and check with the dipstick. Sometimes you need to turn the propeller until you hear a crank.
- A stain on the floor under the engine is **oil**: fuel evaporates.
- **Drain the fuel tanks:** on the first flight of the day, after refuelling, when the aircraft has not flown for a long time, and after rain.
- **Minimum oil temperature before take-off:** PS28 **80 °C**, P2008 and P2002 **75 °C**. Warm up at **1000–1200 RPM**.
- Equipment: all three types have **hydraulic disc brakes**. Radios: **1** in the PS28, **2** in the P2008 and P2002.
check: fleet-oil-ps28, fleet-drain, fleet-stain

## Taxiing
src: Phase 1 TM p.33 · SoP2026 L4–L7
- The **P2008 and Cruiser** steer with **differential braking**; the **P2002** mainly with the **rudder pedals**.
- Avoid taxiing above 1000 RPM while braking, and reduce to idle when turning.
- Taxi speed: **20 kt** ground speed.
check: fleet-steer, fleet-taxi-speed

## Carburettor heat
src: SoP2026 E243–J247 · Phase 1 TM p.58–59
Carburettor heat **must be used** in cruise and in a prolonged descent whenever carburettor icing can be expected:
- OAT **below +15 °C and above −5 °C** with **visible moisture**, or
- RPM **below 2000** (Tecnam fleet) / **below 4500** (Cruiser fleet).
In the circuit it is set **as required** abeam the threshold and must be turned **OFF on short final**.
check: fleet-carb, fleet-carb-final

## Questions

? fleet-type-p2008 | choice | Phase 1 TM p.15
Which ICAO type designator do you write in the flight plan for the P2008?
+ P208
- P2008
- TP28
- SIRA
= P208. The PS28 Cruiser is CRUZ, the P2002 is SIRA.

? fleet-type-ps28 | choice | Phase 1 TM p.15
Which ICAO type designator is the PS28 Cruiser?
- PS28
+ CRUZ
- CRUI
- P208
= CRUZ.

? fleet-type-p2002 | choice | Phase 1 TM p.15
Which ICAO type designator is the Tecnam P2002?
- P202
- P2002
+ SIRA
- CRUZ
= SIRA (P2002 Sierra).

? fleet-vr | number | SoP2026 D4–D7 · Phase 1 TM p.34
What is the rotation speed Vr of the school aircraft?
answer: 55
unit: kt
= Vr is 55 kt on the PS28, P2008 and P2002.

? fleet-vx | choice | SoP2026 E4–E7 · Phase 1 TM p.34
What is the initial climb speed (Vx) of the school aircraft?
- 55 kt
+ 60 kt
- 65 kt
- 70 kt
= Vx 60 kt, then Vy 65 kt.

? fleet-vy | choice | SoP2026 F4–F7 · Phase 1 TM p.34
What is the climb speed after take-off (Vy) of the school aircraft?
- 60 kt
+ 65 kt
- 70 kt
- 75 kt
= Vy 65 kt.

? fleet-app-full | choice | SoP2026 I4–I7
What is the approach speed with full flaps?
+ 60 kt
- 65 kt
- 70 kt
- 55 kt
= Flaps full 60 kt, flaps T/O 65 kt, flaps 0° 70 kt.

? fleet-app-0 | choice | SoP2026 G4–G7
What is the approach speed with flaps 0°?
- 60 kt
- 65 kt
+ 70 kt
- 80 kt
= Flaps 0° 70 kt.

? fleet-app-to | choice | SoP2026 H4–H7
What is the approach speed with flaps in the T/O position?
- 60 kt
+ 65 kt
- 70 kt
- 75 kt
= Flaps T/O 65 kt.

? fleet-va-ps28 | choice | SoP2026 M5
What is the manoeuvring speed Va of the PS28 Cruiser?
+ 88 kt
- 96 kt
- 98 kt
- 105 kt
= PS28 88 kt, P2002 96 kt, P2008 98 kt.

? fleet-va-p2008 | choice | SoP2026 M6
What is the manoeuvring speed Va of the P2008?
- 88 kt
- 96 kt
+ 98 kt
- 110 kt
= P2008 98 kt.

? fleet-va-p2002 | choice | SoP2026 M7
What is the manoeuvring speed Va of the P2002?
- 88 kt
+ 96 kt
- 98 kt
- 102 kt
= P2002 96 kt.

? fleet-glide-p2008 | number | SoP2026 M10 · Phase 1 TM p.31
What is the best glide speed of the P2008?
answer: 71
unit: kt
= P2008 71 kt, P2002 69 kt, PS28 Cruiser 60 kt.

? fleet-glide-p2002 | choice | SoP2026 M11 · Phase 1 TM p.31
What is the best glide speed of the P2002?
- 60 kt
+ 69 kt
- 71 kt
- 65 kt
= P2002 69 kt.

? fleet-glide-ps28 | choice | SoP2026 M9 · Phase 1 TM p.31
What is the best glide speed of the PS28 Cruiser?
+ 60 kt
- 65 kt
- 69 kt
- 71 kt
= PS28 Cruiser 60 kt.

? fleet-vs-p2008 | choice | SoP2026 K6
What are the stall speeds of the P2008 (flaps full / clean)?
- 31 / 37 kt
+ 40 / 48 kt
- 30 / 40 kt
- 45 / 52 kt
= P2008 40 kt full flaps, 48 kt clean.

? fleet-vs-ps28 | choice | SoP2026 K5
What are the stall speeds of the PS28 Cruiser (flaps full / clean)?
+ 31 / 37 kt
- 40 / 48 kt
- 30 / 40 kt
- 35 / 42 kt
= PS28 31 kt full flaps, 37 kt clean.

? fleet-vs-p2002 | choice | SoP2026 K7
What are the stall speeds of the P2002 (flaps full / clean)?
- 31 / 37 kt
- 40 / 48 kt
+ 30 / 40 kt
- 35 / 45 kt
= P2002 30 kt full flaps, 40 kt clean.

? fleet-taxi-speed | choice | SoP2026 L4–L7
What is the taxi speed given in the SOP?
- 10 kt GS
+ 20 kt GS
- 30 kt GS
- Walking pace only
= 20 kt ground speed.

? fleet-tank-p2008 | choice | SoP2026 C6
What is the fuel tank capacity of the P2008 given in the SOP?
- 100 L
- 114 L
+ 124 L
- 130 L
= P2008 124 L, PS28 114 L, P2002 100 L.

? fleet-tank-ps28 | choice | SoP2026 C5
What is the fuel tank capacity of the PS28 Cruiser given in the SOP?
- 100 L
+ 114 L
- 124 L
- 120 L
= PS28 114 L.

? fleet-tank-p2002 | number | SoP2026 C7
What is the fuel tank capacity of the P2002 given in the SOP?
answer: 100
unit: L
= P2002 100 L.

? fleet-ff | choice | SoP2026 B5–B7
What fuel flow does the SOP give for the P2002?
- 15 L/h
+ 18 L/h
- 19 L/h
- 23 L/h
= P2002 18 L/h; PS28 and P2008 19 L/h.

? fleet-mtow-p2008 | choice | SoP2026 I226–J229
What is the MTOW of the P2008?
- 600 kg
- 620 kg
+ 650 kg
- 750 kg
= P2008 650 kg, P2002 620 kg, PS28 600 kg.

? fleet-mtow-ps28 | choice | SoP2026 J227
What is the MTOW of the PS28 Cruiser?
+ 600 kg
- 620 kg
- 650 kg
- 580 kg
= PS28 600 kg.

? fleet-mtow-p2002 | choice | SoP2026 J229
What is the MTOW of the P2002?
- 580 kg
- 600 kg
+ 620 kg
- 650 kg
= P2002 620 kg.

? fleet-endurance | choice | SoP2026 H320–I323
What is the fuel endurance of the PS28 Cruiser?
- 4 h 30
- 5 h
+ 5 h 30
- 6 h
= PS28 5 h 30; P2008 and P2002 5 h.

? fleet-xw-solo-p2008 | choice | Phase 1 TM p.24 · SoP2026 J6
What is your maximum crosswind solo in the P2008?
+ 10 kt
- 12 kt
- 15 kt
- 18 kt
= Solo 10 kt in the P2008 (15 kt dual).

? fleet-xw-solo-p2002 | choice | Phase 1 TM p.24 · SoP2026 J7
What is your maximum crosswind solo in the P2002?
- 10 kt
+ 12 kt
- 15 kt
- 18 kt
= Solo 12 kt in the P2002 (18 kt, gusts 20 kt, dual).

? fleet-xw-dual-p2002 | choice | Phase 1 TM p.24 · SoP2026 J7
What is the maximum crosswind with an instructor in the P2002?
- 12 kt
- 15 kt
+ 18 kt, gusts 20 kt
- 20 kt, gusts 25 kt
= 18 kt with gusts 20 kt, dual.

? fleet-xw-ps28 | choice | Phase 1 TM p.24 · SoP2026 J5
What are the crosswind limits of the PS28 Cruiser (dual / solo)?
+ 12 kt / 10 kt
- 15 kt / 10 kt
- 18 kt / 12 kt
- 10 kt / 8 kt
= Cruiser 12 kt dual, 10 kt solo.

? fleet-headwind | choice | Phase 1 TM p.24
Which aircraft has a maximum headwind limit (24 kt dual, 20 kt solo)?
+ The PS28 Cruiser
- The P2008
- The P2002
- All three
= Only the Cruiser has a headwind limit. For phase 1 with the P2008, a maximum headwind component of 30 kt is recommended.

? fleet-headwind-p2008 | choice | Phase 1 TM p.56
What maximum headwind component is recommended for phase 1 operations with the P2008?
- 20 kt
- 24 kt
+ 30 kt
- No recommendation
= 30 kt.

? fleet-min-vis | choice | Phase 1 TM p.24 · SoP2026 K22–M22
What is the minimum visibility for a solo flight?
- 5000 m
+ 7000 m
- 8000 m
- 10 km
= Solo 7000 m; dual 5000 m.

? fleet-min-ceil | choice | Phase 1 TM p.24 · SoP2026 K21–M21
What is the minimum ceiling (BKN/OVC) for a solo flight?
- 1500 ft
- 2000 ft
+ 2500 ft
- 3000 ft
= Solo 2500 ft; dual 1500 ft (1000 ft for take-off and landing with a favourable TAF).

? fleet-min-dual | choice | Phase 1 TM p.24
What are the dual (FI) minima for visibility and ceiling?
+ 5000 m and 1500 ft BKN/OVC
- 5000 m and 2500 ft BKN/OVC
- 7000 m and 1500 ft BKN/OVC
- 3000 m and 1000 ft BKN/OVC
= Dual: 5000 m and 1500 ft BKN/OVC.

? fleet-min-1000 | choice | Phase 1 TM p.24
With an instructor, when can you take off and land with a 1000 ft ceiling (BKN/OVC)?
- Never
+ With a favourable TAF (improving trend)
- Only during AFIS hours
- Only on RWY 22
= Dual: permitted with a 1000 ft ceiling and a favourable TAF (improving: higher ceiling, no precipitation, better visibility).

? fleet-temp | choice | Phase 1 TM p.24 · SoP2026 K23–M23
What is the temperature limit?
- Solo flights need 30 °C or less
+ At 35 °C or more: dual at FI discretion, no solo
- 40 °C for all flights
- No temperature limit
= At 35 °C or more, dual flights are at the FI's discretion and solos do not fly.

? fleet-oil-ps28 | choice | SoP2026 A225–B228
What minimum oil temperature does the SOP give for the PS28 Cruiser?
- 60 °C
- 75 °C
+ 80 °C
- 90 °C
= PS28 80 °C; P2008 and P2002 75 °C.

? fleet-oil-tecnam | choice | SoP2026 B227–B228
What minimum oil temperature does the SOP give for the P2008 and P2002?
- 60 °C
+ 75 °C
- 80 °C
- 85 °C
= Tecnam fleet: 75 °C.

? fleet-warmup | choice | SoP2026 D226
At what RPM do you warm up the engine?
- Idle
+ 1000–1200 RPM
- 1500–1800 RPM
- 2000 RPM
= 1000–1200 RPM.

? fleet-oil-check | choice | SoP2026 D227–D228
How do you check the oil level?
+ Open the engine cowling and check with the dipstick
- Read the oil quantity gauge in the cockpit
- Look through the inspection window of the tank
- Ask maintenance, it is not part of the walk-around
= Open the cowling and use the dipstick; sometimes you must turn the propeller until you hear a crank.

? fleet-stain | choice | SoP2026 A229
During the walk-around you find a stain on the floor under the engine. What is it most likely?
+ Oil, because fuel evaporates
- Fuel, because oil stays in the engine
- Brake fluid
- Water from the drain
= A stain that stays is oil: fuel evaporates.

? fleet-drain | choice | SoP2026 A231–B235
When must you drain the fuel tanks? (select all that apply)
+ On the first flight of the day
+ After refuelling
+ After rain
+ When the aircraft has not flown for a long time
- After every touch-and-go
= First flight of the day, after refuelling, after a long time without flying, and after rain.

? fleet-brakes | choice | SoP2026 D231–F234
What type of brakes do the three school aircraft have?
- Mechanical drum brakes
+ Hydraulic disc brakes
- Hydraulic on the P2008 only
- No brakes on the nosewheel, differential braking only
= All three: hydraulic disc brakes.

? fleet-radios | choice | SoP2026 H231–J234
Which aircraft has only one radio?
+ The PS28 Cruiser
- The P2008
- The P2002
- None, they all have two
= PS28: 1 radio; P2008 and P2002: 2.

? fleet-steer | choice | Phase 1 TM p.33
How do you steer the P2002 on the ground?
- Differential braking only
+ Mainly with the rudder pedals
- With the nosewheel tiller
- With the ailerons
= The P2002 steers mainly with the rudder pedals; the P2008 and the Cruiser with differential braking.

? fleet-carb | choice | SoP2026 E243–J246
In cruise, when must you use carburettor heat?
- Only when the RPM drops
+ When OAT is below +15 °C and above −5 °C with visible moisture
- Only below 0 °C
- Never in cruise, only in descent
= OAT between −5 °C and +15 °C with visible moisture (or RPM below 2000 Tecnam / 4500 Cruiser).

? fleet-carb-rpm | choice | SoP2026 E247
Below which RPM must carburettor heat be used on the Tecnam fleet?
- 1500
+ 2000
- 2500
- 4500
= Below 2000 RPM on the Tecnams, below 4500 RPM on the Cruiser fleet.

? fleet-carb-final | choice | Phase 1 TM p.59
If carburettor heat was ON in the circuit, when do you turn it OFF?
- Abeam the threshold
- Turning base
+ On short final
- After landing
= On short final, so that full power is available for a go-around.

? fleet-plan-ff | choice | Phase 2 TM p.38
What general fuel flows do you use for the navigation log (cruise / climb / descent)?
+ 18 / 23 / 12 L/h
- 19 / 25 / 10 L/h
- 20 / 20 / 20 L/h
- 15 / 18 / 12 L/h
= Cruise 18 L/h (0.3 L/min), climb 23 L/h (0.4 L/min), descent 12 L/h (0.2 L/min). Always check the POH of your aircraft.

? fleet-units | choice | Phase 2 TM p.13
In which units are fuel and mass and balance calculated?
- Fuel in kg, M&B in lb
+ Fuel in litres, M&B in kilograms
- Fuel in US gallons, M&B in kilograms
- Both in kilograms
= Fuel in litres (L), mass and balance in kilograms (kg).
