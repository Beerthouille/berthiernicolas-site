# Ground: apron, taxiways and holding points
id: ground
summary: Parking stands, taxi routes, holding points, ground checks and how to vacate the runway at LEBG.

## Key facts {#ground-facts}
src: SoP2026 H88–J106 · AIP LEBG ADC · Phase 1 TM p.40
key: RWY 22 from the apron | holding point **B**, max **3** aircraft
key: RWY 04 from the apron | holding point **A**
key: From the hangars | holding point **C**, then backtrack
key: Ground check from the apron | at the holding point, into the wind if more than **5 kt**
key: Stand 7 | **refuelling only**
key: Stand 13 | **firefighters**
key: Multi-engine priority | stands **4, 5, 6 and 12**
key: Taxi | lights ON, centreline, P2008 and P2002 **1000 RPM**, PS28 **2000–2500 RPM**
key: B occupied after landing | RWY 22: vacate via **A** · RWY 04: backtrack, vacate via **A**
key: Hot spot HS1 | where **TWY C** meets the runway

## Layout of the aerodrome
src: AIP LEBG ADC and PDC · SoP2026 apron and hangar maps
- **TWY A** joins the threshold of **RWY 04** (south-west end) from the apron.
- **TWY B** joins the **middle of the runway** from the apron (apron exit "Gate B").
- **TWY C** is the long taxiway from the **hangars** (Aeroclub and FlyBy) to the runway, north-east of B. Where it meets the runway there is a **hot spot** (HS1): caution, possible runway incursion.
- **TWY D** is the taxiway in front of the hangars.
- The **main fuel storage** is next to the Aeroclub hangar.
[map:apron]
> Schematic, not to scale. Always taxi with the official aerodrome chart in sight.
check: ground-hotspot, ground-map-fuel

## Parking stands
src: SoP2026 H99–H102, apron map · LEBG Airport Briefing p.8
| Stand | Use |
| 3 | **do not park** there, unless AFIS tells you to or all the other GA stands are taken |
| 4, 5, 6 and 12 | priority for **multi-engine** aircraft (kept free for the P2006 when it is flying) |
| 7 | **refuelling only** (temporary parking) |
| 13 | **firefighters** |
| 11 | if the aircraft faces the tower, turn it **manually** before start-up, facing the wind |
Aircraft are parked with the **parking brake on, chocks on** and the **pitot cover** if applicable.

At the hangars, the red hatched areas must be **clear of aircraft at all times**; the other areas are parking areas unless maintenance indicates otherwise.
check: ground-p7, ground-multi, ground-map-p13

## Holding points and ground checks
src: SoP2026 H88–J97, apron map, hangar map · LEBG Airport Briefing p.7–10
| Departure | Holding point |
| RWY 22 from the apron | **B**, max **3 aircraft** on B (wait on the apron if full) |
| RWY 04 from the apron | **A** (if several aircraft are already on A, wait on the apron: do not block B) |
| From the hangars | **C**, then backtrack on the runway |
- When departing from the apron, the ground check is done **at the holding point**, **into the wind if the wind is more than 5 kt**.
- On B (RWY 22), hold slightly to the **left** of the centreline. On A (RWY 04), hold slightly to the **right** of the centreline.
- Ready for departure behind another aircraft? You may pass it on the other side of the centreline to enter the runway, **coordinating on 130.705**.
- At the hangars, the ground check can be done in front of the hangar if the area behind the aircraft is clear; otherwise use **taxiway D** as the ground check spot. Do not block TWY C or holding point C with a ground check. If you are the only aircraft moving at the hangars, you may do it at holding point C.
- Departing from the hangars, you may wait at the parking spot until the oil is warm. If you must move the aircraft before that, do not exceed **1200 RPM** on the P2008/P2002, or the green arc on the PS28.
- Several aircraft may use TWY C at the same time **only if they go in the same direction**: **never in opposite directions**, and nobody vacates via C while an aircraft is holding on C or taxiing the other way.
check: ground-hp-22, ground-gnd-check-wind, ground-hp-b-max

## Taxiing
src: P2008 SOP p.30 · PS28/P2002 SOP p.32 · Phase 1 TM p.33, p.40 · Phase 3 TM p.20
- Taxi lights **ON**, on the **taxiway centreline**. Power: P2008 and P2002 **1000 RPM**, PS28 **2000–2500 RPM**.
- Before moving, check that the taxiway is clear in front and on the side you will first turn to, with the callout **"Clear in front / right / left"**.
- Test the brakes as soon as the aircraft starts moving: first the student, then the instructor.
- Keep the aerodrome chart in front of you. Golden rule: **whenever you taxi, the taxi chart is in sight**.
- Aircraft **joining the apron** have the right of way over those **leaving** it.
- Avoid high power and brakes at the same time; idle helps the aircraft turn.
check: ground-taxi-rpm, ground-right-of-way, ground-golden-taxi

## Vacating the runway
src: SoP2026 H105–H106
Normally you vacate via **B** to the apron. If **B is occupied**:
- Landing **RWY 22**: vacate via **A** (ahead of you).
- Landing **RWY 04**: **backtrack** and vacate via **A**.
check: ground-vacate-22, ground-vacate-04

## Hangars and hot weather
src: LEBG Airport Briefing p.6, p.8
### At the Aeroclub hangars
- Moving an aircraft in or out of the hangar: always **two people**, at slow speed, watching the **tail and the wingtips**. Any contact must be reported at once, with a **safety report**. If the aircraft gets stuck, tell the supervisor straight away.
- Open and close the hangar doors with care.
- FlyBy aircraft park on the **left side** of the ramp.
- Before starting the engine or moving the aircraft, check that **nobody and nothing is behind it**. Start the engine at a safe distance from the hangar.
- The PIC (or the designated student) puts the aircraft back in the hangar, unless agreed otherwise with maintenance, the instructor, the dispatcher or the supervisor.
### Hot weather
- Adjust your circuit so that aircraft at the holding point can depart quickly.
- Limit the engine running time on the ground: do the taxi, departure and emergency briefings **before engine start**, and delay the start if you expect a wait.
- Above **30 °C** OAT, use the **full length of the runway** for take-off.
- RWY 22 in use: if the first two aircraft at the holding point are ready, they can **backtrack together**. One of them vacates via C and holds short of C. This shortens the time on the runway and keeps the engines cooler.
check: ground-hangar-two, ground-hot-30, ground-hangar-start

## Callsign or registration?
src: SoP2026 H51–H52
If you are alone in the aircraft (one aircraft, not a formation):
- use your **callsign** if you are **going to fly**,
- use the **registration** if you are **not going to fly** (for example, moving the aircraft on the ground).
check: ground-callsign, ground-reg

## Taxi briefing
src: Phase 1 TM p.29
Before taxiing, brief:
1. Parking stand
2. Runway in use
3. Expected taxiway routing
4. Runway crossing
5. Threats
> "We are on stand 9, runway in use 04, we expect to taxi to holding point A via A. If any traffic is vacating the runway via B to the apron we will give way before entering the taxiway. There is 15 kt of wind from 090° so we will apply aileron into the wind while taxiing."
check: ground-taxi-brief

## Questions

? ground-hp-22 | choice | SoP2026 H88–I88
You are on the apron and RWY 22 is in use. Which holding point do you use?
- A
+ B
- C
- D
= RWY 22 from the apron: holding point B (max 3 aircraft; wait on the apron if full).

? ground-hp-04 | choice | SoP2026 H89–I89
You are on the apron and RWY 04 is in use. Which holding point do you use?
+ A
- B
- C
- D
= RWY 04 from the apron: holding point A, at the threshold of 04.

? ground-hp-b-max | choice | SoP2026 I88
How many aircraft may wait on holding point B at the same time?
- 1
- 2
+ 3
- No limit
= Maximum 3 aircraft on B, so the taxiway is not blocked. If it is full, wait on the apron.

? ground-hp-b-full | choice | SoP2026 I88
Holding point B is full. What do you do?
- Wait on TWY A
+ Wait on the apron
- Line up and wait on the runway
- Taxi to holding point C
= Wait on the apron. A fourth aircraft on B would block taxiway A.

? ground-gnd-check-where | choice | SoP2026 H91–K92, apron map
Departing from the apron, where do you do the ground check (run-up)?
- On the parking stand
+ At the holding point
- On the runway after lining up
- At the hangars
= At the holding point when departing from the apron.

? ground-gnd-check-wind | choice | SoP2026 H91–K92
When must the ground check be done into the wind?
- Always
+ When the wind is more than 5 kt
- When the wind is more than 10 kt
- Never, face the runway
= Into the wind if the wind is more than 5 kt.

? ground-twy-c | choice | SoP2026 H54
When may several aircraft use TWY C at the same time?
- Never
+ Only if they are going in the same direction
- Only during AFIS hours
- Only if one of them is a formation leader
= Multiple traffic can use TWY C only if they are going in the same direction.

? ground-p7 | choice | SoP2026 H100
What is parking 7 used for?
- Multi-engine priority
+ Refuelling only (temporary parking)
- Firefighters
- Long-term parking
= Stand 7 is for refuelling only.

? ground-p13 | choice | SoP2026 H101
Who uses parking 13?
- Multi-engine aircraft
- Visiting aircraft
+ Firefighters
- Helicopters
= Stand 13 is reserved for the firefighters.

? ground-multi | choice | SoP2026 H99
Which stands have priority for multi-engine aircraft? (select all that apply)
+ 4
+ 5
+ 6
+ 12
- 7
- 13
= Stands 4, 5, 6 and 12.

? ground-p11 | choice | SoP2026 H102
Your aircraft is on parking 11, facing the tower. What do you do before start-up?
- Start up and turn on the spot with brake
+ Turn the aircraft manually, facing the wind
- Ask for a pushback
- Nothing special
= On stand 11, if facing the tower, turn the aircraft manually before start, facing the wind.

? ground-parked | choice | SoP2026 apron map
How must aircraft be left parked? (select all that apply)
+ Parking brake on
+ Chocks on
+ Pitot cover, if applicable
- Parking brake released, as the chocks hold the aircraft
- No chocks, as the parking brake holds the aircraft
= Parking brake on, chocks on and pitot cover if applicable. You need both the parking brake and the chocks.

? ground-vacate-22 | choice | SoP2026 H105
You land on RWY 22 and taxiway B is occupied. How do you vacate?
+ Via A
- Via C
- Backtrack and vacate via B
- Hold on the runway until B is free
= Landing 22 with B occupied: continue and vacate via A.

? ground-vacate-04 | choice | SoP2026 H106
You land on RWY 04 and taxiway B is occupied. How do you vacate?
- Continue and vacate via C
+ Backtrack and vacate via A
- Vacate via A without backtracking
- Hold on the runway until B is free
= Landing 04, A is behind you: backtrack and vacate via A.

? ground-callsign | choice | SoP2026 H51–H52
You are alone and going to fly. Which identification do you use on the radio?
+ Your callsign
- The aircraft registration
- "FlyBy" and your student code
- The registration, then the callsign once airborne
= Callsign if going to fly; registration if not going to fly.

? ground-reg | choice | SoP2026 H52
You only move an aircraft on the ground (not going to fly). Which identification do you use?
- Your mission callsign
+ The aircraft registration
- "FlyBy" and your student code
- No call is needed
= Not going to fly: use the registration.

? ground-taxi-rpm | choice | Phase 1 TM p.40 · P2008 SOP p.30 · PS28/P2002 SOP p.32
At what RPM should you taxi a P2008 or P2002?
- Idle
+ 1000 RPM
- 1200 RPM
- 1500 RPM
= 1000 RPM, taxi lights on, on the centreline. Avoid high power and the brakes at the same time; idle helps the aircraft turn.

? ground-taxi-lights | choice | Phase 1 TM p.40 · P2008 SOP p.30
Which light must be ON while taxiing?
- Landing light
+ Taxi light
- Strobe only
- None during the day
= Taxi lights on while taxiing: the light tells others that you are moving or about to move.

? ground-clear | choice | Phase 1 TM p.40
What callout do you make before starting to taxi?
+ "Clear in front / right / left"
- "Brakes released"
- "Taxiing now"
- "Area clear, power set"
= Check that the taxiway is clear in front and on the side you will first turn to: "Clear in front/right/left".

? ground-right-of-way | choice | Phase 1 TM p.40
One aircraft is joining the apron, another is leaving it. Who has the right of way?
+ The aircraft joining the apron
- The aircraft leaving the apron
- The one on the right
- The one that started taxiing first
= Aircraft joining the apron have the right of way over those leaving.

? ground-brake-test | choice | Phase 1 TM p.40
When do you test the brakes?
- Before start-up
+ As soon as the aircraft starts moving
- At the holding point
- During the ground check
= Once the aircraft starts moving: the student gently presses the brakes, then the instructor repeats.

? ground-golden-taxi | choice | Phase 3 TM p.20
What is the golden rule while taxiing at any airport?
- Always follow another aircraft
+ Always have the corresponding taxi chart in sight
- Never taxi faster than 10 kt
- Always ask for progressive taxi
= Whenever the aircraft is taxiing, the corresponding taxi chart must be in sight.

? ground-taxi-brief | order | Phase 1 TM p.29
Put the items of the taxi briefing in order.
1. Parking stand
2. Runway in use
3. Expected taxiway routing
4. Runway crossing
5. Threats
= Stand, runway in use, routing, runway crossings, threats.

? ground-stand3 | choice | LEBG Airport Briefing p.8
When may you park on stand 3?
- Whenever it is free
+ Only if AFIS tells you to, or if all the other GA stands are taken
- Only for refuelling
- Only for the multi-engine P2006
= Do not park on stand 3 unless AFIS instructs you or all the other GA stands are occupied.

? ground-c-opposite | choice | LEBG Airport Briefing p.10
An aircraft is holding on C. May you vacate the runway via C?
- Yes, if you announce it on 125.430 first
- Yes, if you are in formation with it
+ No, not while an aircraft is holding on C
- Yes, TWY C is two-way when traffic is light
= Nobody vacates via C while an aircraft holds on C or taxis the other way. That would put two aircraft on TWY C in opposite directions, which is never allowed.

? ground-hangar-two | choice | LEBG Airport Briefing p.8
How many people must move an aircraft in or out of the hangar?
- One, the PIC
+ Two, at slow speed, watching the tail and the wingtips
- Three, one on each wingtip and one at the tail
- Only a mechanic
= Always two people, at slow speed, with a clear view of the tail and the wingtips. Any contact is reported with a safety report.

? ground-hangar-start | choice | LEBG Airport Briefing p.8
You are about to start the engine at the Aeroclub hangars. What does the SOP require?
+ Nobody and nothing behind it; start away from the hangar
- Start inside the hangar with the doors open, then taxi out slowly
- Only check that the area in front of the propeller is clear
- Nothing special: the ramp in front of the hangar is a parking area
= Before starting the engine or moving the aircraft, check that no people, vehicles or objects are behind it. Start the engine at a safe distance from the hangar, with a clear area behind the aircraft.

? ground-hold-side | choice | LEBG Airport Briefing p.9
RWY 22 in use, you hold at B for your ground check. Where on the taxiway do you hold?
+ Slightly to the left of the centreline
- Slightly to the right of the centreline
- On the centreline, so nobody can pass you
- On the apron, until the runway is free
= On B, hold slightly left of the centreline; on A, slightly right. The other side stays free, so an aircraft ready to go can pass you, coordinating on 130.705.

? ground-hot-30 | choice | LEBG Airport Briefing p.6
Above which outside air temperature must you use the full length of the runway for take-off?
- 20 °C
- 25 °C
+ 30 °C
- 35 °C
= Above 30 °C OAT, take off using the full runway length.

? ground-hotspot | choice | AIP LEBG ADC
Where is the hot spot HS1 at LEBG?
- At holding point A
- At the apron exit, Gate B
+ Where taxiway C meets the runway
- At the hangars on D
= HS1 is where TWY C joins the runway: caution, possible runway incursion.

? ground-hangar-red | choice | SoP2026 hangar map
At the hangars, what is the rule for the red hatched areas?
+ They must be clear of aircraft at all times
- Parking for maintenance only
- Ground check area
- Refuelling area
= The red hatched areas must be clear of aircraft at all times.

? ground-hangar-check | choice | LEBG Airport Briefing p.7 · SoP2026 hangar map
Departing from the hangars, with other aircraft moving, where do you do the ground check?
- On TWY C, stopping on the way to holding point C
+ In front of the hangar if clear behind; else on TWY D
- At holding point C, while the others wait behind you
- On the runway after backtracking, facing into the wind
= In the parking area in front of the hangar if nothing is close behind the aircraft; otherwise use TWY D. This keeps TWY C and holding point C free. Only if you are the only aircraft moving may you do it at holding point C.

? ground-map-hpb | map | SoP2026 H88 · AIP LEBG PDC
map: apron
Tap the holding point you use for RWY 22 when departing from the apron.
+ HPB
= Holding point B, where TWY B meets the runway.

? ground-map-hpa | map | SoP2026 H89 · AIP LEBG ADC
map: apron
Tap the holding point you use for RWY 04 when departing from the apron.
+ HPA
= Holding point A, at the threshold of RWY 04.

? ground-map-hpc | map | SoP2026 H61–H67
map: apron
Departing from the hangars, tap the holding point where you wait before backtracking.
+ HPC
= Holding point C, at the end of the long TWY C from the hangars.

? ground-map-p7 | map | SoP2026 H100
map: apron
Tap the stand used for refuelling only.
+ P7
= Stand 7: refuelling only, temporary parking.

? ground-map-p13 | map | SoP2026 H101
map: apron
Tap the firefighters' stand.
+ P13
= Stand 13.

? ground-map-fuel | map | SoP2026 hangar map · AIP LEBG ADC
map: apron
Tap the main fuel storage.
+ FUEL
= The main fuel storage is next to the Aeroclub hangar.

? ground-map-d | map | SoP2026 H61 · AIP LEBG ADC
map: apron
Tap taxiway D.
+ TWYD
= Taxiway D runs in front of the hangars.
