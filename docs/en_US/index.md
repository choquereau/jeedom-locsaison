# Short-term rental (Location saisonnière)

This plugin runs a short-term rental property from its booking calendars. It needs no hardware: it reads the iCal calendars provided by Airbnb, Booking or any other site, and makes that information available to Jeedom.

## Getting started

1. Plugins → Organization → Location saisonnière → Add.
2. Property tab: paste the calendar export link and click "Test the links". Your bookings should appear.
3. Set the check-in time, the check-out time and the preparation delay.
4. Actions tab: add what Jeedom must do before arrival, on arrival and on departure, then check each list with "Test these actions".
5. Save. The Stays tab shows what the plugin has planned.

The Help tab of each property repeats these steps and gives action examples.

## Calendars

- **iCal addresses**: one address per line. You can enter several sites for the same property: two bookings with the same dates are counted only once.
- **Test the links**: reads the calendars with the settings shown, without saving or triggering anything. Each address gives either the number of events read or an explicit error (link refused, site unreachable, address that is not a calendar).
- **Titles to ignore**: events whose title contains one of these texts are not stays. Default is `Airbnb (Not available)`, which matches blocked days on Airbnb. Separate several texts with a semicolon.

![Property tab after testing the links](../images/en_US/logement.png)

### Where to find the link

**Airbnb**: open the calendar of the listing in host mode, go to the availability settings, then to the calendar synchronisation section and choose to export the calendar. The link ends with `.ics` followed by a key.

**Booking.com**: in the extranet, open the calendar (Rates and availability menu, or Calendar and pricing depending on the version), click "Sync calendars", then the calendar export.

The wording on these sites sometimes changes. This link gives access to your bookings: do not share it.

## Times

Calendars only give dates. The plugin therefore applies:

- the **check-in time** to the first day of the stay (15:00 by default);
- the **check-out time** to the last day (11:00 by default);
- the **preparation before arrival**, in hours (3 by default): when the preparation actions are run. If another stay ends in the meantime, the preparation waits for its departure.

## Actions

Four action lists, in the Actions tab:

| List | Example of use |
|---|---|
| Before arrival | Set the heating back to comfort, switch the water heater on |
| On arrival | Switch a welcome light on, send a notification |
| On departure | Set the heating to eco, notify the person in charge of cleaning |
| If the calendar is no longer read | Notify yourself |

Each action is a Jeedom command or a keyword (scenario, message, variable...). The first three lists are run only once per stay.

"Test these actions" runs the displayed actions right away, even if not saved, with the next known stay or a sample booking. This test does not count as a trigger: the real stay will run its actions normally.

In the options of an action (title, message...), these texts are replaced:

| Text | Replaced by |
|---|---|
| `#logement#` | Property name |
| `#arrivee#` | Arrival date and time |
| `#depart#` | Departure date and time |
| `#nuits#` | Number of nights |
| `#reservation#` | Booking title in the calendar |
| `#code#` | Airbnb booking code, if present in the calendar |
| `#tel4#` | Last four digits of the guest phone number, if present in the calendar |
| `#derniere_synchro#` | Date of the last successful calendar read |
| `#declencheur#` | Name of the additional trigger being run |

![Actions tab with two additional triggers](../images/en_US/actions.png)

## Additional triggers

The three lists above cover preparation, arrival and departure. To act at another time, add a trigger in the Actions tab: a name, a delay (minutes, hours or days), a moment (before or after arrival, before or after departure) and its own actions.

| Example | Setting |
|---|---|
| Switch the water heater on earlier than the heating | 6 hours before arrival |
| Welcome message | 30 minutes after arrival |
| Check-out time reminder | 2 hours before departure |
| Notify the person in charge of cleaning | 30 minutes after departure |

Rules:

- Each trigger is run only once per stay. The Stays tab shows its planned time for each booking, with a tick once it has run.
- A "before arrival" trigger waits for the departure of the previous stay, like the preparation.
- A trigger added when its time has already passed for a stay is not caught up for that stay. Use "Test" to run its actions by hand.
- "After departure" is limited to 24 hours. If Jeedom was stopped and the time is exceeded by more than 12 hours, the trigger is dropped for that stay.
- If the arrival is postponed, "before arrival" triggers already run will run again at the new date.
- The `#declencheur#` variable holds the name of the trigger.

## Stays tab

It lists the known stays with their preparation, arrival and departure times, the planned time of each additional trigger, and lets you read the calendars again.

![Stays tab](../images/en_US/sejours.png)

## Dashboard tile

![Property tile](../images/en_US/tuile.png)

The property tile shows its phase (Vacant, Preparation, Occupied), the next arrival and the next departure, and flags a calendar that is no longer read. To get the standard per-command display back, untick the widget template in the advanced configuration of the equipment.

## Commands

| Command | Content |
|---|---|
| Phase | `libre`, `preparation` or `occupe` |
| Occupied | 1 during a stay |
| Preparation | 1 between the start of the preparation and the arrival |
| Next arrival | Date and time of the next arrival |
| Next departure | Departure of the current stay, otherwise of the next stay |
| Hours before arrival | Delay before the next arrival, -1 if there is none |
| Nights | Length of the current stay, otherwise of the next one |
| Arrival today / Departure today | 1 if an arrival or a departure takes place today |
| Booking, Booking code, Phone | Information about the current stay, otherwise the next one |
| Last synchronisation, Synchronisation OK | State of the last calendar read |
| Calendar not read | 1 when no read has succeeded for the alert delay |
| Refresh | Reads the calendars again immediately |

These commands can be used as triggers or conditions in your scenarios. The values of the Phase command are not translated, so that scenarios keep working whatever the language.

## Calendar monitoring

If a calendar can no longer be read, the last known calendar is kept and the plugin keeps working with it. Beyond the alert delay (6 hours by default):

- a message is added to the Jeedom message center;
- the actions of the "If the calendar is no longer read" list are run, once;
- the "Calendar not read" command switches to 1 and the tile shows it.

The Analysis → Health page of Jeedom also shows the read state of each property.

## Behaviour in special cases

- **First synchronisation during a stay**: nothing is run for that stay, except its departure actions when the time comes.
- **Last-minute booking**: if the preparation or arrival time has already passed when the booking appears, the matching actions are run at once.
- **Booking cancelled or postponed after the preparation**: the departure actions are run. A booking that disappears from the calendar must be missing from two reads in a row before it is considered cancelled.
- **Started stay that disappears from the calendar**: it stays in progress until the known check-out time. Some sites remove the booking on the morning of the departure.
- **Extended stay**: the departure follows the new date.
- **Jeedom stopped at the time of a departure**: the departure actions are run when it restarts.
- **Accuracy**: the state of the stays is evaluated every minute, so an action can run up to one minute late.

## Personal data

- The plugin reads the calendars directly from your Jeedom. It sends no data to its author or to any third party.
- For each stay it keeps in Jeedom: the dates, the booking title and, when the calendar provides them, the booking code and the last four digits of the guest phone number. A stay is forgotten two days after departure.
- This information only leaves Jeedom through the actions you configure yourself, for example a notification that uses `#code#` or `#tel4#`.
- The iCal addresses are saved in the property configuration, and therefore in your Jeedom backups. They give access to your bookings: do not share them, and regenerate them on the booking site if in doubt.
- The plugin only writes in its own folder and in its own log.

## Plugin configuration

Plugins → Plugin management → Location saisonnière:

- **Read the calendars every**: 30 minutes by default, 5 minimum.
- **Alert if a calendar has not been read for**: 6 hours by default, 0 to disable.
- **Developer mode**: shows in the Stays tab a tool that creates a fake stay of a few minutes (`demo.ics`), to watch the triggers.

## Compatibility

Jeedom 4.4 or later. The plugin has no dependency and no daemon.

## Known limits

- Booking exports all its unavailable dates with the same title: a day blocked by hand on Booking is seen as a stay.
- The plugin does not manage door lock access codes.
