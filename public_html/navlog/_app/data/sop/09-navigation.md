# VFR navigation and the nav log
id: navigation
summary: How to prepare the navigation log and the map, the fuel rules, and the techniques used in flight: 5Ts, checklists, ETA and re-routing.

## Key facts {#navigation-facts}
src: Phase 2 TM p.12–58
key: HATs on the map | **Heading – Altitude – Time**
key: Magnetic heading | TH + variation **West** · TH − variation **East**
key: Obstacle clearance | **1000 ft** above the highest obstacle, **2000 ft** over mountainous areas
key: TAS | **90** kt at sea level · **75** climb · **85** descent; **+2 kt per 1000 ft**
key: Climb and descent | **500 ft/min**
key: Standard legs | departure **20 min** · arrival **15 min**
key: Fuel flows | cruise **18** · climb **23** · descent **12** L/h
key: Contingency | the greater of **5 %** of the trip fuel and **5 minutes** of cruise fuel
key: Final reserve | **45 min** holding at 1500 ft, about **15 L**
key: At every point | 5Ts: **Turn – Time – Talk – Throttle – Tanks**

## What the navigation log contains
src: Phase 2 TM p.12–15
A fully completed navigation log, for a local navigation or a cross-country, includes:
- the waypoints, considering restricted / prohibited / dangerous areas
- altitudes, true and magnetic headings, distances
- top of climb (TOC) and top of descent (TOD)
- TAS and groundspeed, times, fuel
- a properly marked map with **HATs: Heading – Altitude – Time**
The data must be correct and represent the real flight: an incorrect nav log can mean cancellation for **lack of knowledge**. Fuel in **litres**, M&B in **kilograms**.
The **map** must have a **circle around each waypoint**, a **straight line** between waypoints, **2-minute markings** along each leg and the **HATs**. Avoid drawing over important features (town names, junctions, rivers).
check: nav-hats, nav-map, nav-wrong-log

## Headings, altitudes and speeds
src: Phase 2 TM p.17–20, p.31
- Measure the **true course** with the plotter aligned with the grid lines of true north.
- Magnetic: **TH + variation West = MH**; **TH − variation East = MH** (the variation is on the chart and on the VAC).
- Apply the wind correction angle: **+ for a correction to the right, − to the left**.
- Fly at least **1000 ft above the highest obstacle**, **2000 ft over mountainous areas**. Above the transition altitude use flight levels (1013); below it, altitudes on the local QNH.
- **TAS**: 90 kt at sea level, 75 kt in climb, 85 kt in descent. At altitude add **2 % of the IAS per 1000 ft**, or simply **+2 kt per 1000 ft**: 4500 ft → 99 kt; 8500 ft → 107 kt.
check: nav-mag-west, nav-obstacle, nav-tas-4500

## Climb, descent, wind and time
src: Phase 2 TM p.22–35
- **TOC / TOD**: altitude change ÷ **500 ft/min** gives the time; the distance comes from the groundspeed. Example: 4500 ft to FL085 ≈ 4000 ft → 8 min.
- Wind: from Windy or AEMET, for each leg.
- **Crosswind** = sin(wind angle) × wind speed. Example: 19° and 25 kt → about 8 kt.
- **Head/tailwind** = cos(wind angle) × wind speed (positive = headwind). GS = TAS − headwind, or TAS + tailwind.
- **Time** (ETE) = distance ÷ groundspeed.
- Standard times for the first and last legs (SEP and MEP): **departure 20 min**, **arrival 15 min**.
- **2-minute markings**: distance of the leg ÷ minutes of the leg × 2 = distance between marks. The faster you go, the further apart they are.
check: nav-toc, nav-xwind, nav-2min

## Fuel
src: Phase 2 TM p.38–40 · school fuel policy (Navlog Maker)
General rule (check the POH): **cruise 18 L/h** (0.3 L/min), **climb 23 L/h** (0.4 L/min), **descent 12 L/h** (0.2 L/min). The fuel on board is calculated for:
1. **Taxi**
2. **Trip**: climb, cruise and descent (total of every leg)
3. **Alternate**: to proceed to the alternate aerodrome
4. **Contingency**: the greater of **5 % of the trip fuel** and **5 minutes of cruise fuel**
5. **Final reserve**: **45 min holding at 1500 ft** above the alternate (or the destination if no alternate is required), ISA: about **15 L** (45 min at 20 L/h, the round figure used for mental maths)
6. **Extra**: if the PIC decides to carry more
> These are the values Navlog Maker uses.
Both the map and the nav log include the route to the **alternate**.
check: nav-fuel-order, nav-contingency, nav-reserve-litres

## Choosing good references
src: Phase 2 TM p.50–51
- **Large and distinctive** features: rivers, lakes, motorways, railways, towns, ridges.
- Features **not easily confused** (avoid two parallel roads).
- Features that **align with the route** confirm your track.
- Prominent man-made structures: airports, factories, power plants, dams (careful with obstacles).
- **Reliable checkpoints at the turning points.**
Weather must be above VFR minima for the route **±1 h** around your departure and arrival times.
check: nav-refs, nav-weather-window

## In flight: 5Ts, checklists, times
src: Phase 2 TM p.53–58
At every point of the navigation, apply the **5Ts: Turn – Time – Talk – Throttle – Tanks**.

A few miles before the point, check the next heading and set the heading bug; at the point, turn and start the chrono. Throttle, Talk and Tanks may not always be needed.
### Checklists and lights
- **After take-off checklist:** memory items, read after **400 ft AGL** whenever possible.
- **Landing light ON** inside the FIZ/CTR; **OFF after leaving** the FIZ/CTR; **ON again when entering** it.
- **Cruise checklist** once levelled and established.
- **Before descent checklist** after getting the weather, before descending to the altitude of the visual point.
- In **class D** airspace, VFR flights do not need a clearance to descend, only to **notify** it.
- **Approach checklist** after the visual point, before joining the circuit; **final checklist** in the circuit (carb heat, clearance).
### ETA
Estimated take-off time + ETE = ETA at the first point; note the **ATA**; next ETA = last ATA + next ETE.
> Example: take-off 09:50 + 0:03 = 09:53; ATA 09:55; next ETA 09:55 + 0:10 = 10:05.
### Re-routing
1. Estimate the new heading and turn to it.
2. Once established, use the plotter for the precise heading and distance.
3. Estimate the new time with the wind.
4. Crosscheck with intermediate references.
check: nav-5t, nav-ldg-light, nav-eta

## Questions

? nav-hats | choice | Phase 2 TM p.12 · SoP2026 H312–I315
What does HATs stand for on the navigation map?
+ Heading, Altitude, Time
- Height, Airspeed, Track
- Heading, Airspeed, Time
- Height, Altitude, Track
= Heading – Altitude – Time.

? nav-map | choice | Phase 2 TM p.15
What must the map include? (select all that apply)
+ A circle around each waypoint
+ A straight line between waypoints
+ 2-minute markings along each leg
+ The HATs
- The frequencies of every aerodrome
= Circles, straight lines, 2-minute markings and HATs.

? nav-mag-west | choice | Phase 2 TM p.18
True heading 090°, variation 2° W. What is the magnetic heading?
+ 092°
- 088°
- 090°
- 270°
= Variation West is added: 090 + 2 = 092°.

? nav-mag-east | choice | Phase 2 TM p.18
True heading 180°, variation 1° E. What is the magnetic heading?
- 181°
+ 179°
- 180°
- 001°
= Variation East is subtracted: 180 − 1 = 179°.

? nav-wca | choice | Phase 2 TM p.31
Course 331° with a wind correction of 5° right. What is the heading?
+ 336°
- 326°
- 331°
- 341°
= Right correction is added: 331 + 5 = 336°.

? nav-obstacle | choice | Phase 2 TM p.19
What minimum clearance above the highest obstacle do you plan?
+ 1000 ft, 2000 ft over mountainous areas
- 500 ft everywhere
- 1500 ft, 3000 ft over mountains
- 2000 ft everywhere
= At least 1000 ft above the highest obstacle and 2000 ft over mountain areas.

? nav-ta | choice | Phase 2 TM p.19
Above the transition altitude, which altimeter setting do you use?
- Local QNH
+ Standard 1013 hPa (flight levels)
- QFE
- Regional QNH
= Above the TA: flight levels with 1013. Below the TA: altitudes with the local QNH.

? nav-tas-sl | choice | Phase 2 TM p.20
What TAS do you use at sea level for cruise, in climb and in descent?
+ 90 / 75 / 85 kt
- 100 / 70 / 90 kt
- 90 / 65 / 80 kt
- 85 / 75 / 90 kt
= 90 kt cruise at sea level, 75 kt climb, 85 kt descent.

? nav-tas-4500 | number | Phase 2 TM p.20
With 90 kt IAS at 4500 ft, what is your TAS using the "+2 kt per 1000 ft" rule?
answer: 99
tol: 0
unit: kt
= 90 + 2 × 4.5 = 99 kt.

? nav-tas-6500 | number | Phase 2 TM p.20
With 90 kt IAS at 6500 ft, what is your TAS using the "+2 kt per 1000 ft" rule?
answer: 103
unit: kt
= 90 + 2 × 6.5 = 103 kt.

? nav-tas-8500 | number | Phase 2 TM p.20
With 90 kt IAS at 8500 ft, what is your TAS using the "+2 kt per 1000 ft" rule?
answer: 107
unit: kt
= 90 + 2 × 8.5 = 107 kt.

? nav-toc | number | Phase 2 TM p.22
You climb from 4500 ft to FL085 (about 4000 ft) at 500 ft/min. How many minutes does the climb take?
answer: 8
unit: min
= 4000 ÷ 500 = 8 min.

? nav-tod | number | Phase 2 TM p.23
You descend from FL085 to 2000 ft (about 6500 ft) at 500 ft/min. How many minutes does the descent take (rounded)?
answer: 13
tol: 0.5
unit: min
= 6500 ÷ 500 = 13 min.

? nav-xwind | choice | Phase 2 TM p.32
Which formula gives the crosswind component?
+ sin(wind angle) × wind speed
- cos(wind angle) × wind speed
- tan(wind angle) × wind speed
- wind speed ÷ 2
= Crosswind = sin(angle) × wind speed; head/tailwind = cos(angle) × wind speed.

? nav-xwind-calc | choice | Phase 2 TM p.32
Course 331°, wind 350° / 25 kt. What is the crosswind component (about)?
- 4 kt
+ 8 kt
- 12 kt
- 24 kt
= Angle 19°, sin 19° × 25 ≈ 8 kt.

? nav-gs | choice | Phase 2 TM p.33
TAS 100 kt with a 15 kt headwind. What is the groundspeed?
+ 85 kt
- 115 kt
- 100 kt
- 92 kt
= GS = TAS − headwind = 85 kt.

? nav-ete | number | Phase 2 TM p.34
A 30 NM leg at 90 kt groundspeed. How many minutes?
answer: 20
unit: min
= Time = distance ÷ GS = 30 ÷ 90 h = 20 min.

? nav-std-dep | choice | Phase 2 TM p.35
What standard time do you plan for the departure leg (SEP fleet)?
- 10 min
- 15 min
+ 20 min
- 30 min
= Departures 20 min, arrivals 15 min.

? nav-std-arr | choice | Phase 2 TM p.35
What standard time do you plan for the arrival leg?
- 10 min
+ 15 min
- 20 min
- 25 min
= Arrivals 15 min.

? nav-2min | choice | Phase 2 TM p.36
A leg of 30 NM takes 20 minutes. How far apart are the 2-minute marks?
+ 3 NM
- 1.5 NM
- 2 NM
- 6 NM
= 30 ÷ 20 × 2 = 3 NM.

? nav-fuel-rates | choice | Phase 2 TM p.38
What are the general fuel flows for cruise, climb and descent?
+ 18, 23 and 12 L/h
- 19, 19 and 19 L/h
- 18, 25 and 10 L/h
- 20, 23 and 15 L/h
= Cruise 18 L/h (0.3/min), climb 23 L/h (0.4/min), descent 12 L/h (0.2/min). Check the POH.

? nav-fuel-order | order | Phase 2 TM p.39
Put the fuel components in the usual order of the fuel calculation.
1. Taxi
2. Trip (climb, cruise, descent)
3. Alternate
4. Contingency
5. Final reserve
6. Extra
= Taxi, trip, alternate, contingency, final reserve, extra.

? nav-contingency | choice | Phase 2 TM p.39 · school fuel policy
What is the contingency fuel?
+ The greater of 5 % of the trip fuel and 5 minutes of cruise fuel
- 5 % of the trip fuel, whatever the flight
- 10 % of the trip fuel
- 15 minutes of cruise
= The greater of 5 % of the trip fuel and 5 min of cruise fuel. On a short flight, 5 min of cruise is more than 5 % of the trip.

? nav-reserve-litres | number | Phase 2 TM p.39 · school fuel policy
How many litres is the final reserve (45 min at the 20 L/h figure used for mental maths)?
answer: 15
unit: L
= 45 min at 20 L/h = 15 L.

? nav-final-reserve | choice | Phase 2 TM p.39
How is the final reserve defined?
+ 45 min holding at 1500 ft above the alternate (or destination), ISA
- 30 min at cruise power
- 10 % of the trip fuel
- 20 L whatever the aircraft
= 45 min holding at 1500 ft above the alternate aerodrome, or the destination if no alternate is required, in ISA: about 15 L.

? nav-alt-route | choice | Phase 2 TM p.40
Must the route to the alternate be on the map and the nav log?
+ Yes, both
- Only on the nav log
- Only on the map
- No, it is planned in flight
= Both the map and the nav log must include the route to the alternate.

? nav-5t | order | Phase 2 TM p.53
Put the 5Ts in order.
1. Turn
2. Time
3. Talk
4. Throttle
5. Tanks
= Turn, Time, Talk, Throttle, Tanks.

? nav-5t-when | choice | Phase 2 TM p.53–54
When do you apply the 5Ts?
+ Whenever you reach one of the points of the navigation
- Only at the first point
- Every 10 minutes
- Only before descending
= At every point of the navigation.

? nav-heading-bug | choice | Phase 2 TM p.53
What should you do a few miles before reaching the visual notification point?
+ Check the next heading and preselect it on the heading bug
- Start the descent
- Call the destination
- Change tanks
= Anticipate: check the next heading and set the bug; at the point, turn and start the chrono.

? nav-ldg-light | choice | Phase 2 TM p.55–56
When is the landing light ON during a VFR navigation?
+ Inside the FIZ/CTR: OFF after leaving it, ON again when entering
- During the whole flight
- Only on final
- Only at night
= Landing light ON until leaving the FIZ/CTR, OFF after, ON again when entering the FIZ/CTR.

? nav-after-to | choice | Phase 2 TM p.55
How is the after take-off checklist done?
+ By memory, then read after 400 ft AGL whenever possible
- Read and do on the runway
- At the first navigation point
- It is not used on navigation flights
= Memory items, read after 400 ft AGL whenever possible.

? nav-class-d | choice | Phase 2 TM p.56
In class D airspace, does a VFR flight need a clearance to descend?
- Yes, always
+ No, it only notifies it
- Only below 3000 ft
- Only at night
= In class D, VFR flights don't need a clearance to descend but must notify it.

? nav-approach-cl | choice | Phase 2 TM p.56
When do you do the approach checklist?
+ After passing the visual notification point, before joining the circuit
- On downwind
- Before the descent
- On short final
= After the visual point and before joining the traffic pattern.

? nav-eta | choice | Phase 2 TM p.57
Estimated take-off 09:50, ETE to the first point 3 min. ATA at the first point 09:55; next ETE 10 min. What is the next ETA?
- 10:03
+ 10:05
- 10:00
- 10:08
= Next ETA = last ATA + ETE = 09:55 + 0:10 = 10:05.

? nav-reroute | order | Phase 2 TM p.58
Re-routing to a new point. Put the steps in order.
1. Estimate the new heading
2. Turn to that heading
3. Once established, find the precise heading with the plotter
4. Measure the distance
5. Estimate the time with the wind
6. Crosscheck with intermediate references
= Estimate, turn, plotter heading, distance, time, crosscheck.

? nav-refs | choice | Phase 2 TM p.50–51
Which features make good VFR references? (select all that apply)
+ Rivers, lakes and motorways
+ Features that align with your route
+ Distinctive features at turning points
- Two similar parallel roads
- Small isolated farms
= Large, distinctive, unambiguous features, aligned with the route, and reliable checkpoints at turning points.

? nav-weather-window | choice | Phase 2 TM p.8
For which period must the weather be above VFR minima?
+ ±1 h around your departure and arrival times
- At departure only
- ±30 min around the arrival
- The whole day
= Including a period of ±1 h around departure and arrival times.

? nav-wrong-log | choice | Phase 2 TM p.13
Your nav log contains incorrect data. What can happen?
+ Flight cancelled for lack of knowledge
- Nothing, the instructor corrects it
- You fly but get a warning
- You must fly the reserve nav log
= Navigation logs with incorrect data may mean cancellation for lack of knowledge.
