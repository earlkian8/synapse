**Company Setup** → **Locations** is where your people work: each **site** is a place on a map with a **fence** around it — a circle, or a shape you draw — that clock-ins are checked against, its **office network**, and the clock it keeps.

## The map

Every active site is drawn on the map with its fence, above a table of sites: each with its address, its fence, the clock it keeps, its office network, how many people are based there, and the schedule and policy it gives them. Click a row to find the site on the map.

If an attendance policy checks where people punch but you haven't drawn a single site yet, the page warns you that nothing is being checked. If a policy checks the office network but no site has one yet, it warns you about that too.

## Adding a site

1. Choose **New location**.
2. Place it: **search for an address**, choose **Use my location**, or click the map. Drag the pin to adjust, or type the latitude and longitude.
3. Choose its fence:
    - **Circle** — set the **radius**, from 25 metres to 5 kilometres (150 metres to start). The fence is drawn as you slide.
    - **Draw a shape** — for a site no circle fits, such as a long warehouse or a campus along a road. Click the map at each corner, in order round the site; the last corner joins the first. Drag a corner to move it; **Undo corner** and **Clear** start over. A shape needs at least three corners, can't cross itself, and must fit within 5 kilometres of its centre.
4. Give it a name and address and, optionally, a **default schedule** and **attendance policy** for the people based there.
5. If the site is in another time zone, turn on **Keeps its own clock** and pick the zone.

## A site's own clock

Every day is judged on the company's clock unless the person's base site keeps its own. Then their **late**, their **today**, and which day a punch belongs to are all read on the site's clock — a 9:00 start in Tokyo is 9:00 Tokyo time. The day remembers the clock it was judged on, so its times are shown on that clock on the attendance board and in the app.

## Who is based where

Open a site's **People based here** to tick who works there. Star one site as a person's **primary** site — they can have only one.

A person is checked against the fences of the sites they are based at. Someone based nowhere is checked against every active site — so a company with one office just draws it, and is done.

## The office network

A site's **office network** is its internet connection — the office Wi-Fi. Every phone and laptop in the office goes online through the same router, so SYNAPSE sees the same address for all of them. A punch that comes from that address was made on the site's network, even indoors where GPS is weak, and even from a laptop that doesn't know where it is.

Open a site's menu and choose **Office network**. There are three ways to give a site its network, and you can use any of them together:

- **Type its address.** If your internet plan has a fixed address, add it, or a range such as `203.0.113.0/28`. Opening the page from the office shows the address SYNAPSE sees you on — choose **Add this connection**.
- **Give it a dynamic DNS name.** If your address changes but your router keeps a name such as `office.example.ddns.net` pointed at itself, add the name. SYNAPSE looks it up every few minutes, so it follows the router.
- **Let it learn.** If your address changes and nobody can say to what:
    - **Learn from this site's kiosks and QR screens** (on by default). They stand on the site, so the address they reach SYNAPSE from is the office's. A new address is picked up within minutes.
    - **Learn from people punching here** (off by default). An address counts once two different people punch from it on the same day, each inside the fence with a sure location. One person alone can't teach it their home's address.

A learned address stops counting after three days without being seen, because your provider will give the old address to someone else. Learned addresses are listed with where they came from and when they were last seen; **Forget** one you don't recognise. Each new learned address is also written to the activity log.

> [!NOTE]
> If the page says it sees you on a **local address** (such as 192.168.1.20), either SYNAPSE runs inside your office network — then add your network's range, such as `192.168.1.0/24` — or the server isn't passing on people's real addresses, which whoever runs SYNAPSE can fix.

## What happens to a punch outside the fence

That's the [attendance policy](/help/company-setup/attendance-policies)'s choice:

- **Off** — the punch is recorded, with the nearest site and the distance;
- **Flag** — it's accepted, and the day waits for a manager's sign-off;
- **Block** — it's refused, and the person is told the nearest site and how far away they are.

The policy also says what shows a punch was on site: being inside the fence, coming through the office network, or both — and, with both, whether either one is enough. Every punch keeps whether it was inside the fence and whether it came through the office network, whatever the policy says.

Only punches from the web, the mobile app and QR stations are checked; times HR enters by hand aren't. A punch the phone saved while it was offline isn't shown to be on the office network, since it was sent from wherever the phone next found a connection. A phone's location has some uncertainty, and a punch counts as inside when it could be inside. For a shape, the distance is measured to its nearest edge.

## Archiving and deleting

**Archive** a site to stop checking punches against it. Punches made there keep naming it. A site that any punch names can't be deleted permanently — it stays archived, so past days can still say where their punches were.

> [!NOTE]
> Moving or archiving a site doesn't re-judge past punches. A punch is judged where it was made.
