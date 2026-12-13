# LEBG aerodrome & AFIS
id: lebg
summary: Burgos/Villafría: runway, frequencies, opening and AFIS hours, the FIZ, the traffic circuit and the local rules.

## Key facts {#lebg-facts}
src: SoP2026 A9–I28, A31–G34, D36–D46, A320–C322 · VAC LEBG
key: Runway | **04/22**, 2100 × 45 m
key: Elevation | about **3000 ft** (2962 ft on the VAC)
key: Burgos Information / Traffic | **125.430**
key: AFIS | Monday to Friday **10:30–18:00** LT, no AFIS on Saturday and Sunday
key: SOP table in UTC | add **2 h** in summer, **1 h** in winter
key: Burgos FIZ | about **10 NM**, SFC to **5500 ft** AMSL, active during AFIS hours
key: Vitoria CTA around the FIZ | up to **FL095**; base **5500 ft** above the FIZ, **4000 ft** north to east and south-west, **5000 ft** north-west, **6000 ft** south, none south-east
key: Circuit | **4000 ft** AMSL, north of the runway only
key: Touch-and-goes at once | **1** during AFIS hours, **2** outside (max 1 solo)
key: IFR traffic | from **30 min** before the ETA until landed, and from **15 min** before the EOBT until **5 min** after departure: no VFR enters the FIZ, no VFR starts taxiing
key: Cartuja Monastery | avoid overflying it, especially **15:00–16:00** LT

## Runway, elevation and frequencies
src: SoP2026 A9–I12, K14–M15 · AIP LEBG ADC and VAC
Burgos/Villafría (LEBG) has one runway, **04/22**, **2100 × 45 m** (AIP: 2099 × 45 m), magnetic directions 043° / 223°.
Aerodrome elevation is about **3000 ft** (2962 ft on the VAC).
| Service | Frequency |
| Burgos Information (AFIS) / Burgos Traffic | 125.430 |
| Vitoria Tower (LEVT, CTA above the FIZ) | 118.450 |
| FlyBy Operations LEBG | 130.705 |
| Logroño Tower (LERJ) | 118.580 |
| FlyBy Operations LERJ | 122.705 |
| VOR/DME BUR | 111.40 |
check: lebg-rwy-dims, lebg-elev, lebg-afis-freq

## Fuel {#lebg-fuel-section}
src: SoP2026 C8, F9–H12, H100
- Fuel available at LEBG: **AVGAS 100LL**, during aerodrome operating hours.
- To refuel, contact **FlyBy Ops** and ask for a refuel.
- Parking **7** is the refuelling stand: temporary parking only.
check: lebg-fuel, lebg-refuel

## Opening hours and AFIS
src: SoP2026 A14–I28 · Phase 1 TM p.93
The SOP table is written in **UTC**: add **2 h in summer** and **1 h in winter** to get local time.

Once converted, the hours are the same all year:
| Local time | Mon & Thu | Tue, Wed, Fri | Sat | Sun |
| Aerodrome opens | 08:00 | 09:30 | 09:30 | 09:30 |
| AFIS | 10:30–18:00 | 10:30–18:00 | no AFIS | no AFIS |
| Aerodrome closes | 20:00 | 19:00 | 18:30 | 19:00 |
During AFIS hours, call **"Burgos Information"**.

Outside AFIS hours the same frequency (125.430) is used **air to air**, calling **"Burgos Traffic"**: the aerodrome is then an uncontrolled aerodrome.
- Operations are permitted outside AFIS hours, as an uncontrolled aerodrome.
- Ground movements are permitted **15 min before opening** and **20 min after closing**, unless otherwise stated.
!> In winter, civil twilight can come before the aerodrome closing time: it limits VFR day flights.
check: lebg-afis-hours, lebg-callsign-afis, lebg-afis-gen

## The Burgos FIZ
src: SoP2026 A266 · VAC LEBG
The Burgos FIZ (also RMZ and FPMZ) is roughly circular, with a radius of about **10 NM** around the aerodrome, from the surface to **5500 ft AMSL**. The FIZ is active during AFIS hours. The RMZ and FPMZ stay active during the aerodrome's public and restricted use hours, so also outside AFIS hours.

Above it lies the **Vitoria CTA** (Vitoria Tower, 118.450). Around it, the CTA starts lower: see the next section.

The visual reporting points, plus the school point **Tunnels**:
| Point | Place |
| N | San Martín de Ubierna |
| W | Las Quintanillas |
| S | Cogollos |
| E | Villasur de Herreros |
| E-1 | Gravera de Espinosa de Juarros |
| Tunnels | school point, about 3 NM west-north-west of the field |
[map:area]
check: lebg-fiz-radius, lebg-fiz-limits, lebg-map-e1

## The Vitoria CTA around the FIZ
src: SoP2026 E249 (Vitoria CTA chart) · VAC LEBG
The **Vitoria CTA** (Vitoria Tower, **118.450**) covers the whole Burgos area up to **FL095**, out to about 20 NM. Its lower limit is not the same everywhere: above the FIZ it starts at the top of the FIZ, and each sector around the FIZ has its own base.
| Sector | Towards | Vitoria CTA |
| Above the FIZ | the aerodrome, Burgos | **5500 ft** AMSL – FL095 |
| North to east | Montorio, Poza de la Sal, Briviesca, Belorado | **4000 ft** AMSL – FL095 |
| North-west | Villadiego, Sasamón, Isar | **5000 ft** AMSL – FL095 |
| South-west | Estépar, Santa María del Campo | **4000 ft** AMSL – FL095 |
| South | Lerma, Covarrubias | **6000 ft** AMSL – FL095 |
| South-east | Pineda de la Sierra, Barbadillo | no Vitoria CTA |
[map:cta]
- Outside the FIZ, stay **below the base** of the sector if you do not want to call Vitoria. To fly at or above it, request entry on **118.450** first.
- In most sectors the base is **lower than the top of the FIZ**: leaving the FIZ at 5000 ft to the north, north-east or south-west puts you inside the CTA.
!> Climbing out of the FIZ is not enough to know where you are: check which sector you are entering, its base can be 4000, 5000 or 6000 ft.
> Memory aid: north to east and south-west **4000**, north-west **5000**, above the FIZ **5500**, south **6000**, all up to **FL095**. South-east: no CTA.
check: lebg-cta-map-6000, lebg-cta-north-5000, lebg-cta-upper

## Traffic circuit and touch-and-goes
src: SoP2026 D36–D46 · LEBG Airport Briefing p.5, p.11 · Phase 1 TM p.57–58 · Solo FM p.29
- The circuit is flown **only north of the runway**: left-hand for RWY 04, right-hand for RWY 22.
- Circuit altitude: **4000 ft AMSL** (1000 ft AGL + about 3000 ft elevation).
- Traffic coming from the **south** (S or E) goes to **E-1**, then to the field, **crosses the runway at 4000 ft** and joins the **downwind** of the north circuit: left-hand for RWY 04, right-hand for RWY 22.
- Maximum aircraft doing touch-and-goes at the same time: **1 during AFIS hours**, **2 outside AFIS hours (max 1 solo)**.
check: lebg-circuit-alt, lebg-circuit-04, lebg-tg-noafis

## IFR traffic in the FIZ
src: SoP2026 A31–G34 · LEBG Airport Briefing p.5
When an IFR aircraft of code letter **B, C or D** is expected to enter or leave the FIZ, no inbound VFR traffic enters the FIZ and no outbound traffic starts taxiing:
- **Arrival:** from **30 min before the IFR ETA** until the IFR traffic has landed.
- **Departure:** from **15 min before the IFR EOBT** until **5 min after** it has departed.
- During that period **all VFR traffic stays outside 15 NM** from VOR/DME BUR.
> Example: IFR EOBT 1100 → no taxi from 1045 until 5 min after the IFR departure (1105 if it leaves on time).
check: lebg-ifr-arr, lebg-ifr-dep, lebg-ifr-15nm

## Local rules around the aerodrome
src: SoP2026 A320–C328, E320–F322, A243–C248 · LEBG Airport Briefing p.6, p.18, p.23
- **Cartuja Monastery (noise abatement):** avoid overflying it, especially between **15:00 and 16:00 LT**. Whenever possible, turn before reaching it. It is 2.15 NM from the BUR VOR, on the extended base leg of RWY 04. Departing RWY 22, try not to overfly the monastery and the city of Burgos until passing **4000 ft**, provided safety is maintained.
- **Fire department runway checks:** around **13:00 LT** and **16:30 LT**, in addition to the regular inspections.
- **Without AFIS**, the airport vehicle (PMA) may call in **Spanish** before entering the runway. If you see a vehicle on the runway: **go around immediately**, then fill in a **safety report**.
- The FIZ is **class G** airspace, with AFIS during AFIS hours and air-to-air coordination outside them. FlyBy aircraft may be **inside the FIZ at 5000 ft over the BUR VOR** for simulated IFR exercises: coordinate with them.
- **Outside AFIS hours**, give your departure and arrival notifications to the dispatcher or supervisor on **130.705** and make sure they acknowledge (they update ICARO): the departure before the flight plan expires, the arrival **no later than 30 min after landing**.
- The runway is considered **occupied** when an aircraft is on the runway, on final or on base, or when a vehicle is on the runway.
- If the Vitoria CTA is saturated, fly outside the CTA sector limits.
check: lebg-cartuja-time, lebg-fire-checks, lebg-rwy-occupied

## Questions

? lebg-rwy-dims | choice | SoP2026 B11 · AIP LEBG ADC
What are the dimensions of the runway at LEBG?
- 1800 × 30 m
+ 2100 × 45 m
- 2100 × 30 m
- 2500 × 45 m
= Runway 04/22 is 2100 × 45 m (the AIP gives 2099 × 45 m).

? lebg-rwy-names | choice | AIP LEBG ADC
Which runway designators does LEBG have?
- 03/21
+ 04/22
- 05/23
- 06/24
= One runway, 04/22, with magnetic directions 043° and 223°.

? lebg-elev | choice | SoP2026 D38–D39 · VAC LEBG
What is the approximate elevation of LEBG?
- 1500 ft
- 2000 ft
+ 3000 ft
- 4000 ft
= About 3000 ft (2962 ft on the VAC). That is why the circuit is at 4000 ft AMSL.

? lebg-afis-freq | number | SoP2026 D10–D11 · Phase 1 TM p.93
What is the frequency of Burgos Information / Burgos Traffic?
answer: 125.43
tol: 0.001
unit: MHz
= 125.430 MHz, used by AFIS during AFIS hours and air to air ("Burgos Traffic") outside them.

? lebg-ops-freq | choice | SoP2026 K15–L15 · Phase 1 TM p.93
What is the FlyBy Operations frequency at LEBG?
- 122.705
+ 130.705
- 123.450
- 118.450
= 130.705 MHz, also used air to air between FlyBy traffic. 122.705 is FlyBy Operations at LERJ; the generic 123.450 is not used.

? lebg-levt-freq | choice | SoP2026 E10–E11 · VAC LEBG
What is the frequency of Vitoria Tower, which controls the CTA above the Burgos FIZ?
+ 118.450
- 118.580
- 125.430
- 118.275
= Vitoria 118.450. 118.580 is Logroño Tower; 118.275 is Madrid Control (west).

? lebg-lerj-freq | choice | SoP2026 I10–I11 · Phase 1 TM p.94
What is the frequency of Logroño (LERJ) Tower?
- 118.450
+ 118.580
- 122.705
- 125.430
= LERJ TWR 118.580. FlyBy Operations at LERJ is 122.705.

? lebg-vor | choice | SoP2026 M14–M15 · VAC LEBG
What is the frequency of the BUR VOR/DME?
- 110.40
+ 111.40
- 113.40
- 114.80
= BUR VOR/DME: 111.40.

? lebg-fuel | choice | SoP2026 F9–G12
Which fuel is available at LEBG, and when?
- Jet A-1, H24
+ AVGAS 100LL, during aerodrome operating hours
- AVGAS 100LL, during AFIS hours only
- MOGAS, during aerodrome operating hours
= AVGAS 100LL during aerodrome operating hours.

? lebg-refuel | choice | SoP2026 C8
How do you get your aircraft refuelled at LEBG?
- Call Burgos Information and request the fuel truck
+ Contact FlyBy Ops and ask for a refuel
- Taxi to parking 7 and wait
- Ask your instructor to fill the request form
= Contact FlyBy Ops and ask for a refuel. Parking 7 is a temporary stand for refuelling only.

? lebg-utc-summer | choice | SoP2026 I14
The aerodrome hours table in the SOP is in UTC. What do you add in summer to get local time?
- 1 hour
+ 2 hours
- 3 hours
- Nothing, the table is in local time
= Summer: UTC + 2. Winter: UTC + 1.

? lebg-utc-winter | choice | SoP2026 I20
In winter, how do you convert the SOP table times (UTC) into local time?
+ Add 1 hour
- Add 2 hours
- Subtract 1 hour
- Subtract 2 hours
= Winter: UTC + 1.

? lebg-afis-hours | choice | Phase 1 TM p.93 · SoP2026 B16–F17
What are the AFIS hours at LEBG, in local time?
- Monday to Sunday, 09:30–19:00
+ Monday to Friday, 10:30–18:00
- Monday to Saturday, 10:30–18:00
- Monday to Friday, 08:30–16:00
= Monday to Friday, 10:30–18:00 LT (08:30–16:00 UTC in summer, 09:30–17:00 UTC in winter). No AFIS at weekends.

? lebg-afis-weekend | choice | SoP2026 G16–H17
Is there AFIS at LEBG on Saturday and Sunday?
- Yes, with reduced hours
+ No: the aerodrome is open but without AFIS, call "Burgos Traffic"
- No: the aerodrome is closed at weekends
- Only on Sunday
= No AFIS at weekends. The aerodrome is open and operates as an uncontrolled aerodrome: "Burgos Traffic" on 125.430.

? lebg-open-mon | choice | SoP2026 B15, E15
On which days does LEBG open earlier, at 08:00 local time?
- Every weekday
+ Monday and Thursday
- Tuesday and Friday
- Saturday and Sunday
= Monday and Thursday: 08:00 LT (06:00 UTC in summer). The other days: 09:30 LT.

? lebg-close-sat | choice | SoP2026 G18, G24
At what local time does LEBG close on Saturday?
- 17:00
+ 18:30
- 19:00
- 20:00
= Saturday: 18:30 LT (16:30 UTC in summer, 17:30 UTC in winter).

? lebg-close-mon | choice | SoP2026 B18, E18
At what local time does LEBG close on Monday and Thursday?
- 18:30
- 19:00
+ 20:00
- 21:00
= Monday and Thursday: 20:00 LT. Tuesday, Wednesday, Friday and Sunday: 19:00 LT. Saturday: 18:30 LT.

? lebg-callsign-afis | choice | Phase 1 TM p.93
Outside AFIS hours, how do you call on 125.430?
- Burgos Information
- Burgos Tower
+ Burgos Traffic
- Burgos Radio
= Outside AFIS hours the frequency is used air to air: "Burgos Traffic".

? lebg-outside-afis | choice | SoP2026 A27
Can you operate at LEBG outside AFIS hours?
+ Yes, as an uncontrolled aerodrome (see procedures)
- No, never
- Only with the FI SUP on board
- Only for IFR traffic
= Operations are permitted outside AFIS hours as an uncontrolled aerodrome.

? lebg-ground-mvt | choice | SoP2026 A28
When are ground movements permitted around the aerodrome opening hours?
- Only between opening and closing
+ From 15 min before opening until 20 min after closing, unless otherwise stated
- From 30 min before opening until 30 min after closing
- From 20 min before opening until 15 min after closing
= 15 min before opening and 20 min after closing, unless otherwise stated.

? lebg-twilight | choice | SoP2026 A26
Why can the closing time of LEBG be irrelevant for a winter VFR day flight?
- Because AFIS stops at 16:00
+ Because civil twilight can be earlier than the aerodrome closing time
- Because the fuel service closes earlier
- Because the FIZ becomes a CTR
= In winter, civil twilight can be earlier than the closing hour, which limits VFR day flights.

? lebg-afis-gen | gen | SoP2026 A14–I24 · Phase 1 TM p.93
data: {"offset": {"summer": 2, "winter": 1}, "open": {"mon": "08:00", "tue": "09:30", "wed": "09:30", "thu": "08:00", "fri": "09:30", "sat": "09:30", "sun": "09:30"}, "close": {"mon": "20:00", "tue": "19:00", "wed": "19:00", "thu": "20:00", "fri": "19:00", "sat": "18:30", "sun": "19:00"}, "afis": {"days": ["mon", "tue", "wed", "thu", "fri"], "from": "10:30", "to": "18:00"}}
gen: afis
What is the situation at LEBG at that time?
= Convert UTC to local time (summer +2, winter +1), then read the table: aerodrome hours, and AFIS Monday to Friday 10:30–18:00 LT.

? lebg-fiz-radius | choice | SoP2026 A266 · VAC LEBG
What is the radius of the Burgos FIZ?
- 5 NM
- 8 NM
+ 10 NM
- 15 NM
= About 10 NM around the aerodrome.

? lebg-fiz-limits | choice | VAC LEBG
What are the vertical limits of the Burgos FIZ?
- SFC – 4500 ft AMSL
+ SFC – 5500 ft AMSL
- SFC – FL095
- 1000 ft AGL – 5500 ft AMSL
= SFC to 5500 ft AMSL. Above the FIZ the Vitoria CTA starts at 5500 ft; around it, the CTA sectors start between 4000 and 6000 ft.

? lebg-fiz-active | choice | VAC LEBG
When is the Burgos FIZ active?
- H24
+ During AFIS hours only
- From sunrise to sunset
- When Vitoria Tower is open
= The FIZ is active only during AFIS hours (the RMZ and FPMZ during the published hours of use).

? lebg-cta-upper | choice | SoP2026 E249
What is the upper limit of the Vitoria CTA sectors around Burgos?
- 5500 ft AMSL
- FL065
+ FL095
- FL115
= All the sectors, and the part above the FIZ, go up to FL095.

? lebg-cta-above-fiz | choice | SoP2026 E249
Directly above the Burgos FIZ, where does the Vitoria CTA start?
- 4000 ft AMSL
- 5000 ft AMSL
+ 5500 ft AMSL
- 6000 ft AMSL
= At 5500 ft AMSL, the top of the FIZ, up to FL095.

? lebg-cta-north | choice | SoP2026 E249
Outside the FIZ to the north and north-east (Montorio, Briviesca), where does the Vitoria CTA start?
+ 4000 ft AMSL
- 5000 ft AMSL
- 5500 ft AMSL
- 6000 ft AMSL
= 4000 ft AMSL up to FL095, the lowest base around Burgos (same as the south-west sector).

? lebg-cta-nw | choice | SoP2026 E249
Outside the FIZ to the north-west (Villadiego, Sasamón), where does the Vitoria CTA start?
- 4000 ft AMSL
+ 5000 ft AMSL
- 5500 ft AMSL
- 6000 ft AMSL
= 5000 ft AMSL up to FL095.

? lebg-cta-sw | choice | SoP2026 E249
Outside the FIZ to the south-west (Estépar, Santa María del Campo), where does the Vitoria CTA start?
+ 4000 ft AMSL
- 5000 ft AMSL
- 5500 ft AMSL
- 6000 ft AMSL
= 4000 ft AMSL up to FL095.

? lebg-cta-south | choice | SoP2026 E249
Outside the FIZ to the south (Lerma, Covarrubias), where does the Vitoria CTA start?
- 4000 ft AMSL
- 5000 ft AMSL
- 5500 ft AMSL
+ 6000 ft AMSL
= 6000 ft AMSL up to FL095, the highest base around Burgos.

? lebg-cta-se | choice | SoP2026 E249
What does the Vitoria CTA chart show south-east of the FIZ (Pineda de la Sierra)?
- A sector from 4000 ft AMSL
- A sector from 6000 ft AMSL
+ No Vitoria CTA sector
- The FIZ extends there up to FL095
= The chart shows no Vitoria CTA sector south-east of the FIZ.

? lebg-cta-map-6000 | map | SoP2026 E249
map: cta
Tap the sector where the Vitoria CTA starts at 6000 ft AMSL.
+ S
= The south sector (Lerma, Covarrubias) starts at 6000 ft, the highest base around Burgos.

? lebg-cta-map-5000 | map | SoP2026 E249
map: cta
Tap the sector where the Vitoria CTA starts at 5000 ft AMSL.
+ NW
= The north-west sector (Villadiego, Sasamón) starts at 5000 ft.

? lebg-cta-map-4000 | map | SoP2026 E249
map: cta
Tap every sector where the Vitoria CTA starts at 4000 ft AMSL.
+ N
+ SW
= Two sectors start at 4000 ft: north to east (Montorio, Briviesca) and south-west (Estépar).

? lebg-cta-north-5000 | choice | SoP2026 E249 · Phase 2 TM
You leave the FIZ towards Briviesca (north-east) at 5000 ft. Where are you?
+ Inside the Vitoria CTA: request entry on 118.450 first
- Below the Vitoria CTA: no call needed
- Still in the FIZ, which goes up to 5500 ft everywhere
- In the south-east area, with no CTA
= North-east of the FIZ the CTA starts at 4000 ft, so 5000 ft is inside it: request entry on 118.450 first.

? lebg-cta-south-5500 | choice | SoP2026 E249 · Phase 2 TM
Outside the FIZ, you fly south towards Lerma at 5500 ft. Do you need to call Vitoria?
- Yes, the CTA starts at 4000 ft there
- Yes, the CTA starts at 5500 ft everywhere
+ No, the CTA starts at 6000 ft there: you are below it
- No, there is no CTA to the south
= The south sector starts at 6000 ft. Below it, there is no need to call 118.450, but monitoring it is good practice.

? lebg-point-n | choice | VAC LEBG
Which village is reporting point N?
+ San Martín de Ubierna
- Las Quintanillas
- Cogollos
- Villasur de Herreros
= N = San Martín de Ubierna; W = Las Quintanillas; S = Cogollos; E = Villasur de Herreros; E-1 = Gravera de Espinosa de Juarros.

? lebg-point-s | choice | VAC LEBG
Which village is reporting point S?
- Las Quintanillas
+ Cogollos
- Ibeas de Juarros
- Modúbar de la Emparedada
= S = Cogollos.

? lebg-point-w | choice | VAC LEBG
Which village is reporting point W?
- San Martín de Ubierna
+ Las Quintanillas
- Villasur de Herreros
- Buniel
= W = Las Quintanillas.

? lebg-point-e1 | choice | VAC LEBG
What is reporting point E-1?
- Villasur de Herreros
+ Gravera de Espinosa de Juarros
- Ibeas de Juarros
- The Tunnels
= E-1 is the gravel pit of Espinosa de Juarros, between E and S, about 5 NM south-east of the field.

? lebg-map-n | map | VAC LEBG
map: area
Tap reporting point N.
+ N
= N (San Martín de Ubierna) is about 10 NM north-north-west of the field.

? lebg-map-e1 | map | VAC LEBG
map: area
Tap reporting point E-1.
+ E1
= E-1 (Gravera de Espinosa de Juarros) is about 5 NM south-east of the field, between S and E.

? lebg-map-w | map | VAC LEBG
map: area
Tap reporting point W.
+ W
= W (Las Quintanillas) is about 10 NM west of the field.

? lebg-map-tun | map | SoP2026 arrivals map
map: area
Tap the Tunnels.
+ TUN
= The Tunnels are the school turning point about 3 NM west-north-west of the field, used on arrival from N and W.

? lebg-circuit-side | choice | SoP2026 D36–D37
On which side of the runway is the traffic circuit at LEBG?
+ North of the runway only
- South of the runway only
- North for RWY 04, south for RWY 22
- Either side, at AFIS discretion
= The circuit is only north of the runway.

? lebg-circuit-alt | choice | SoP2026 D38–D39 · Phase 1 TM p.57–58
What is the circuit altitude at LEBG?
- 3000 ft AMSL
- 3500 ft AMSL
+ 4000 ft AMSL
- 4500 ft AMSL
= 4000 ft AMSL: 1000 ft AGL + about 3000 ft of elevation.

? lebg-circuit-04 | choice | SoP2026 D36–D37
With the circuit north of the runway, which circuit do you fly on RWY 04?
+ Left-hand
- Right-hand
- Either, as instructed by AFIS
- Right-hand during AFIS hours, left-hand outside
= RWY 04 points north-east: the north side is on your left, so left-hand circuit. RWY 22: right-hand.

? lebg-circuit-south | choice | SoP2026 D40–D41 · LEBG Airport Briefing p.11
You arrive from S or E. How do you join the circuit?
- Via E-1, then join a south downwind, the mirror of the north one
+ Via E-1, cross the runway at 4000 ft, join the north downwind
- Via the Tunnels, then join the north downwind at 4000 ft
- Overhead the field at 5000 ft, then join any downwind
= From S or E you go to E-1, then to the field: you cross the runway at 4000 ft and join the downwind of the north circuit (left-hand for RWY 04, right-hand for RWY 22).

? lebg-tg-afis | choice | SoP2026 D43–D45 · Solo FM p.29
How many aircraft may do touch-and-goes at the same time during AFIS hours?
+ 1
- 2
- 3
- No limit
= 1 during AFIS hours; 2 outside AFIS hours (max 1 solo).

? lebg-tg-noafis | choice | SoP2026 D46 · Solo FM p.29
Outside AFIS hours, how many aircraft may do touch-and-goes at the same time?
- 1
+ 2, with a maximum of 1 solo
- 2, both may be solo
- 3, with a maximum of 1 solo
= Outside AFIS hours: 2 aircraft, maximum 1 solo.

? lebg-ifr-codes | choice | SoP2026 A31
The FIZ restriction for IFR traffic applies to IFR aircraft of which code letters?
- A only
+ B, C and D
- C and D only
- All IFR traffic
= Code letters B, C and D.

? lebg-ifr-arr | choice | SoP2026 A32
An IFR aircraft (code C) has an ETA of 1215. From when may inbound VFR traffic not enter the FIZ?
- 1200, until the IFR traffic has landed
+ 1145, until the IFR traffic has landed
- 1145, until 5 min after it has landed
- 1130, until the IFR traffic has landed
= From 30 min before the IFR ETA until it has landed: 1215 − 30 min = 1145. The "5 min after" applies only to IFR departures.

? lebg-ifr-dep | choice | SoP2026 A33, G33
IFR traffic has an EOBT of 1100 and departs on time. When may you not start taxiing?
- 1030 to 1100
+ 1045 to 1105
- 1045 to 1115
- 1050 to 1110
= From 15 min before the EOBT until 5 min after the departure: 1045 to 1105, because it leaves on time. In the same window, no VFR enters the FIZ.

? lebg-ifr-15nm | choice | SoP2026 A34
During the IFR traffic window, where must all VFR traffic stay?
- Below 3500 ft
- Over their reporting point
+ Outside 15 NM from VOR/DME BUR
- On the ground
= All VFR traffic stays outside a 15 NM radius from VOR/DME BUR.

? lebg-ifr-gen | gen | SoP2026 A31–G34
data: {"arrBefore": 30, "depBefore": 15, "depAfter": 5}
gen: ifr
Work out the restriction window.
= In both windows, no VFR enters the FIZ and no VFR starts taxiing. Arrival: from ETA − 30 min until landed. Departure: from EOBT − 15 min until 5 min after departure.

? lebg-cartuja-time | choice | LEBG Airport Briefing p.18 · SoP2026 A320–C322
Between which local times is it most important to avoid overflying the Cartuja Monastery?
- 13:00 and 14:00
+ 15:00 and 16:00
- 13:00 and 16:30
- 16:00 and 18:00
= Noise abatement: avoid overflying it, especially between 15:00 and 16:00 LT. Whenever possible, turn before reaching it.

? lebg-cartuja-where | choice | SoP2026 A323–A324
Where is the Cartuja Monastery?
+ 2.15 NM from the BUR VOR, on the extended base leg of RWY 04
- Under the downwind leg of RWY 22
- Next to reporting point W
- Inside the restricted area LED10
= 2.15 NM from BUR, on the extended base leg of RWY 04.

? lebg-cartuja-22 | choice | SoP2026 A325–C328
Departing RWY 22, until when should you try not to overfly the monastery and the city of Burgos?
- Until 3500 ft
+ Until passing 4000 ft, provided safety is maintained
- Until reaching the exit point
- Until 5000 ft, in all cases
= Until passing 4000 ft, provided that safety is maintained.

? lebg-fire-checks | choice | LEBG Airport Briefing p.6 · SoP2026 E320–F322
At about what local times does the fire department check the runway?
+ 13:00 and 16:30
- 12:00 and 16:00
- 10:30 and 18:00
- 15:00 and 16:00
= Around 13:00 LT and 16:30 LT, in addition to the regular inspections.

? lebg-rwy-occupied | choice | SoP2026 A243–C245
When is the runway considered occupied? (select all that apply)
+ An aircraft is on the runway
+ An aircraft is on final
+ An aircraft is on base
+ A vehicle is on the runway
- An aircraft is on downwind
- An aircraft is waiting at the holding point
= Aircraft on the runway, on final or on base, or a vehicle on the runway. An aircraft on downwind or at the holding point does not make the runway occupied.

? lebg-pma-vehicle | choice | LEBG Airport Briefing p.6
Outside AFIS hours, on short final, you see the airport vehicle on the runway. What do you do?
- Land long, beyond the vehicle
- Call the vehicle in English and continue
+ Go around immediately, then fill in a safety report
- Land and vacate via A
= Go around immediately and fill in a safety report. Without AFIS the vehicle may call in Spanish, so keep a good lookout.

? lebg-ifr-exercise | choice | LEBG Airport Briefing p.23
Which FlyBy traffic may you meet inside the FIZ, over the BUR VOR?
- Gliders at 3500 ft
+ FlyBy aircraft at 5000 ft doing simulated IFR exercises
- Only aircraft in the circuit at 4000 ft
- None: the VOR area is closed to VFR
= FlyBy aircraft may be at 5000 ft over the BUR VOR for simulated IFR exercises: coordinate with them.

? lebg-notif-arr | choice | LEBG Airport Briefing p.6
Outside AFIS hours, when must you give your arrival notification to the dispatcher or supervisor on 130.705?
- Before take-off
- Only if you land late
+ No later than 30 minutes after landing
- At the end of the day
= No later than 30 min after landing (the departure notification before the flight plan expires). Make sure they acknowledge: they update ICARO.

? lebg-cta-saturated | choice | SoP2026 A247–C248
The Vitoria CTA is saturated. What do you do?
- Hold at your exit point until Vitoria accepts you
+ Fly outside the CTA sector limits
- Climb above FL095
- Return to the field
= Fly outside the CTA sector limits.
