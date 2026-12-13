# ac-extract

Reads AzerothCore boss scripts and turns their event schedules into data:

- `data/ac/<raid>/<boss>.json`: raw extract, every value with its source `file:line`
- `reports/timer-diff-<raid>.md`: AzerothCore values against the current DBM module values
- `data/generated/<Raid>.lua`: journal data skeleton (`DBMJ_Data`) for the DBM-Journal addon
- `reports/calibration-<boss>-<date>.md`: cast times measured in recorded fights
  (Transcriptor) against the AzerothCore values

Plain PHP 8.2, no framework. Composer is only needed to run the tests.

## Requirements

| What | Where (default) | Option |
|---|---|---|
| AzerothCore checkout (scripts and `data/sql`) | `<repo>/.refs/ac` | `--ac=DIR` |
| Client DBC files: `Spell.dbc`, `SpellCastTimes.dbc`, `SpellDuration.dbc`, `SpellDifficulty.dbc` | `<repo>/.refs/client-dbc` | `--dbc=DIR` |
| DBM addon folders | `<repo>` | `--dbm=DIR` |

A sparse checkout of AzerothCore is enough:

```sh
git clone --filter=blob:none --sparse https://github.com/azerothcore/azerothcore-wotlk .refs/ac
git -C .refs/ac sparse-checkout set \
    src/server/scripts/Northrend/IcecrownCitadel \
    src/server/scripts/Northrend/CrusadersColiseum \
    data/sql/base/db_world/creature_template.sql \
    data/sql/base/db_world/creature_text.sql \
    data/sql/base/db_world/spell_dbc.sql \
    data/sql/base/db_world/spelldifficulty_dbc.sql \
    data/sql/updates/db_world data/sql/updates/pending_db_world
```

The DBC files are extracted from the client's MPQ archives (`DBFilesClient\*.dbc`).
Without them the tool still runs, but spell names, cast times and the check
"does the client know this spell id" are skipped.

## Usage

```sh
tools/ac-extract/bin/ac-extract list
tools/ac-extract/bin/ac-extract all icc        # extract + diff + lua + journal
tools/ac-extract/bin/ac-extract extract icc    # data/ac/icc/*.json
tools/ac-extract/bin/ac-extract diff icc       # reports/timer-diff-icc.md
tools/ac-extract/bin/ac-extract lua icc        # data/generated/IcecrownCitadel.lua
tools/ac-extract/bin/ac-extract journal icc    # DBM-Journal/Data/IcecrownCitadel.lua
tools/ac-extract/bin/ac-extract extract icc --boss=sindragosa
tools/ac-extract/bin/ac-extract calibrate icc  # reports/calibration-<boss>-<date>.md
```

`diff`, `lua` and `journal` read the JSON files written by `extract`.

## What is extracted

| JSON key | Content |
|---|---|
| `enums` | `spells` (with client spell data), `events`, `groups`, `texts`, `actions`, `phases`, `npcs`, `other` |
| `classes` | AI classes, their script name, creature entries, whether they belong to the boss (`main`) |
| `schedules` | every `ScheduleEvent`, `RescheduleEvent`, `Repeat`, `DelayEvents`, `CancelEvent`, `SetPhase`, TaskScheduler `Schedule`/`Repeat`, `AddEventAtOffset`, `ScheduleEnrageTimer` call: `min`/`max` in ms, group, phase, class, method, event case, conditions, difficulty |
| `events` | per class and event: spells cast in its case, texts, initial delays with their origin, repeat delays |
| `casts` | every use of a `SPELL_*` constant with its role (`cast`, `remove`, `ref`) |
| `talks` | `Talk(SAY_*)` calls joined with `creature_text` |
| `phaseTransitions` | what happens under a health check, on `SetPhase` and in `DoAction` handlers |
| `difficultyBranches` | everything that depends on 10/25 or normal/heroic, including `RAID_MODE` |
| `unparsed` | calls that were recognised but could not be evaluated, with the reason |

Durations understood: chrono literals (`10s`, `3050ms`, `10min`), sums, plain
integers (milliseconds), `Milliseconds()`/`Seconds()`, `randtime`, `urand`,
ternaries, `RAID_MODE`, casts, and variables with a single definition in the
same function or class. Ternaries and `RAID_MODE` produce `variants`, one per
branch, each tagged with the difficulties it applies to (`10N`, `25N`, `10H`,
`25H`).

## How it works, and where it stops

The parser is not a C++ front end. `Cpp\Source` blanks comments and string
contents, `Cpp\Scanner` follows braces and splits the text into statements,
tracking for each one the enclosing class, method, `case` labels and `if`
conditions. Calls are then picked out of the statements by name.

Known limits:

- Values that only exist at runtime (travel time, remaining cooldowns, loop
  counters) are not evaluated. They are listed under `unparsed`.
- Conditions are kept as text. Only difficulty checks (`IsHeroic()`,
  `Is25ManRaid()`, `GetDifficulty() == ...`) are interpreted.
- An early `return` only narrows the conditions of later statements when it is
  a difficulty or health check. A `break` out of a `case` always does.
- Timers set by spell scripts, auras or the core (for example a periodic
  trigger) are not events and do not appear in `schedules`.
- Macros and templates are not expanded.

## Timer diff

An AzerothCore event and a DBM timer are paired when they refer to the same
spell: same id, another difficulty variant, a triggered spell, or the same
name. Then:

- **repeat**: the delay the event re-arms itself with, against the timer's
  default value and the values it is started with in the spell's own combat log
  or unit cast handler
- **first**: the delay scheduled on engage, against the value started in
  `OnCombatStart`

Tolerance is 0.5 s. A `CD` timer showing the lower end of an AzerothCore range
is a match. A pull timer that equals the AzerothCore delay plus the spell's
cast time is a match and says so. Retry branches (target not found, boss
busy) are shown but not compared. Follow-up events (`case A: ScheduleEvent(B,
1s)`) inherit the timing of the event that triggers them; such values are
marked `derived`.

The report is a mechanical baseline. Delays set from phase changes ("AC
other") are listed but not judged; `docs/RECON.md` section 4 has the manual
analysis.

### Triage

"DBM missing" only means that no interval timer refers to the spell of an
event. Often that is fine: DBM follows the ability through a timer keyed on
another spell or in another module, or it is a filler cast, roleplay or an
internal step that should not have a bar. A boss entry of the raid config
records such a decision once, with the reason:

```php
'triage' => [
    'EVENT_ICY_GRIP' => ['tracked', 'timerNextBlisteringCold counts down to the grip.'],
    'EVENT_CLEAVE' => ['none', 'Filler cast.'],
    'npc_tirion_fordringAI::*' => ['none', 'Roleplay.'],
    'EVENT_KINETIC_BOMB' => ['note', 'Not a real mismatch: ...'],
],
'unparsed' => [
    'WalkTimeTo(' => 'Outro movement; not a gameplay timer.',
],
```

- A key is `<class>::<EVENT>`, `<EVENT>`, `<class>::*` or `*` (every row of
  the boss); the most specific one wins.
- `tracked` and `none` replace the verdict "DBM missing" with `tracked` and
  `no timer`. They never touch a row that has a timer.
- `note` adds the reason to the row and leaves the verdict alone. Use it for
  a MISMATCH that is an artefact of the comparison.
- `unparsed` matches part of the raw source text of an "Unparsed" entry and
  prints the reason below it as "Looked at".

The summary then counts under "DBM missing" and "unparsed" only what nobody
has looked at. An entry that no longer classifies anything, because the event
is gone or DBM has a timer for it now, is listed under "Stale triage entries"
so it does not hide a later change.

### Changes against upstream

After the summary the report lists every timer value in the raid's DBM folder
that differs from a baseline commit: timer definitions
(`mod:New...Timer(value, ...)`) and `:Start()` / `:Restart()` / `:Update()`
calls, each with old value, new value and source.

```sh
tools/ac-extract/bin/ac-extract diff icc                      # baseline: upstream/main
tools/ac-extract/bin/ac-extract diff icc --baseline=v1.2.3    # any git ref
```

The baseline is the merge base of that ref and `HEAD`, so new upstream commits
that are not merged yet do not show up as changes. The list is built from the
module sources (line diff against `git show <base>:<file>`), uncommitted edits
included. The "AC source" column is the `-- AC: <file>:<line>` comment next to
the value: on the same line, on the lines directly above it, or on the timer's
definition. Text after `Was`, `Upstream note` or `TODO` is left out. A call
that only moved to another function with the same value is not listed.

Without a git repository, or when `upstream/main` does not exist, the section
is skipped. An explicit `--baseline` that cannot be resolved is an error.

## Journal data

`journal <raid>` builds the data file the DBM-Journal addon ships. It merges
two sources per boss:

| Source | Content |
| --- | --- |
| `data/journal/<raid>/<boss>.php` | written by hand: summary, phases, which abilities are shown, roles, texts, strategy |
| `data/ac/<raid>/<boss>.json` | the extract: timer values and their source lines |

A text file never contains a timer value. It names the AzerothCore event, and
the value is looked up in the extract, so every number in the journal can be
traced to a script line. The build fails, and writes nothing, when a spell id
is not in the client's `Spell.dbc`, an event or source line no longer exists,
a role or key is unknown, or a required text is empty. After an AzerothCore
update, run `all <raid>` and fix what it reports.

```php
return [
    'summary' => '...',
    'phases' => [[
        'name' => 'Phase 1',
        'trigger' => 'Pull',
        'abilities' => [
            [
                'spell' => 69278,                  // name, icon and difficulty variants come from the DBC
                'roles' => ['ranged', 'healer'],   // leave out when it concerns everyone
                'important' => true,               // candidate for the compact panel and Focus mode
                'text' => '...',
                'heroic' => '...',                 // optional: what changes on heroic
                'heroicOnly' => true,              // optional
                'size' => 25,                      // optional: only on 10 or 25
                'timer' => 'EVENT_GAS_SPORE',
                'arrow' => ['mode' => 'to', 'aura' => 69279],   // optional, see below
            ],
            ['name' => 'Cultist wave', 'icon' => 'Interface\\Icons\\...', 'text' => '...'],   // no spell
        ],
    ]],
    'strategy' => ['general' => '...', 'tank' => '...', 'healer' => '...', 'melee' => '...', 'ranged' => '...'],
    'heroic' => '...',       // what changes in heroic mode
    'verify' => ['...'],     // open points to check in game
];
```

Texts are a string or a list of lines. Timer forms:

| Form | Meaning |
| --- | --- |
| `'EVENT_X'` | first cast as scheduled on engage, repeat from the event's own reschedule |
| `['event' => 'EVENT_X', 'first' => 1021]` | first cast from the schedule call on that source line |
| `['event' => 'EVENT_X', 'cd' => 201]` | repeat from that source line |
| `['first' => 128, 'cd' => false]` | by line only; `false` leaves a value out |

Optional timer keys: `class` (AI class, when several schedule the same event),
`file`, `note` and `firstNote` (shown next to the value). A delay that the
script computes at run time is not written; it is added to `verify` instead.

In the output, `first` and `cd` are `{ min, max }` in seconds. Values that
differ by difficulty add `byDifficulty`; values that depend on the fight state
add `conditional = true`.

Arrow keys (the addon shows the arrow through `DBM.Arrow` while a raid member
carries the debuff):

| Key | Meaning |
| --- | --- |
| `mode` | `'to'` or `'away'` |
| `aura` | spell id of the debuff that marks the player; must exist in the client DBC. Difficulty variants are matched by name in game. |
| `show` | `'others'` (default): everybody except the marked players sees it. `'marked'`: only marked players, pointing at each other. |
| `distance` | optional, yards at which the arrow hides |
| `time` | optional, seconds after which it hides at the latest |

Only give an ability an arrow when a debuff names the player. Abilities whose
target is not in the combat log (boss target scans, emotes) are left to the
arrows of the DBM modules.

## Calibration

`calibrate <raid>` reads the fights recorded with the
[Transcriptor](https://github.com/Zidras/Transcriptor-WOTLK) addon and measures
when the boss really cast its abilities.

```sh
tools/ac-extract/bin/ac-extract calibrate icc                    # newest log of the client
tools/ac-extract/bin/ac-extract calibrate icc --boss=sindragosa
tools/ac-extract/bin/ac-extract calibrate icc --log=/path/to/Transcriptor.lua
tools/ac-extract/bin/ac-extract calibrate icc --write            # also store the values
```

The log is `WTF/Account/<account>/SavedVariables/Transcriptor.lua` below the
client directory, which comes from `--wow=DIR`, `$WOW_DIR` or the first line of
`tools/deploy.local`. With several accounts the newest file is read. The client
writes the file on logout or `/reload`, not during the fight. The tool only
reads it; account, character and realm names are neither printed nor written
to the report.

A pull is everything between DBM's pull and its kill or wipe, so DBM has to be
running while Transcriptor records. Per boss, difficulty and ability the report
`reports/calibration-<boss>-<newest log date>.md` lists:

| Column | Meaning |
|---|---|
| Timed by | the combat log event used: cast start, else cast success, else summon, else aura applied |
| First | first cast after the pull, as `min / median / max (pulls)`. For abilities of a later journal phase: after the last stage change DBM announced before the cast |
| Interval | gaps between two casts of the same creature, all pulls pooled. Gaps with a stage change in them are left out |
| First AC, Interval AC | the script's range from the journal data, for this difficulty |
| Verdict | `ok`, `DIFFERS (first, interval)`, `check first` (a stage relative first cast is off), `not seen`, or empty when there is nothing to compare |

An ability is found by its spell id and difficulty variants, or by its name
when none of those ids was logged (the journal may name the debuff while the
log shows the cast). Several events of one cast (three players hit, five adds
summoned) count once. Creature spells that are not in the journal are listed
in a second table; that is where missing journal entries and wrong spell ids
show up.

Tolerances: a first cast may be 0.5 s early or 1.5 s late; an interval may be
0.5 s shorter, and its median 1.5 s longer. Late is the normal direction,
because the server holds events back while the boss is casting. Stage
relative first casts get 2 s.

A gap of twice or three times the script interval means a cast in between did
not happen: an interrupt locked the spell school, there was no valid target,
the boss was moving. Such gaps are shown as "+1 skipped" and left out of the
interval, as long as ordinary gaps remain to judge it by.

Combat log lines from the half second before DBM's pull line are counted
too, so auras the boss puts up on engage are seen.

### Writing the values into the journal

`--write` stores the measured values in `data/calibration/<raid>/<boss>.json`
(difficulties that are not in the log keep their old values) and regenerates
the journal data. `journal <raid>` merges those files from then on:

```lua
timer = {
	first = { min = 20, max = 25 },                  -- AzerothCore
	cd = { min = 40, max = 45 },
	observed = {
		["25N"] = {
			pulls = 4,
			first = { min = 21.3, median = 22.4, max = 24.8, n = 4 },
			cd = { min = 40.9, median = 42.6, max = 45.2, n = 9 },
		},
	},
}
```

The Timers tab of DBM-Journal shows them in the "Seen" column as
`22.4 / 40.9-45.2 (calibrated)` for the difficulty they were measured on; they
replace the values the addon measures itself. A first cast is only stored for
the phase the ability is first listed in, and not at all when a later phase had
no stage change to count from.

Nothing changes the DBM modules automatically. A `DIFFERS` row is a reason to
look at the script line again and, if the script really behaves differently
from what the module assumes, to change the module by hand.

## Adding a raid

Create `config/raids/<key>.php` (see `icc.php` for the keys). Each boss needs
its script files, creature id and DBM module path. `main` lists the AI classes
that make up the encounter; without it, every AI class registered for the
boss's creature id is used. `triage` and `unparsed` are optional, see
"Triage". `journal` is the DBM mod name of the boss, `zone`
the zone name the client reports inside the raid, and `order` sorts the raids
in the journal (highest first).

## Tests

```sh
cd tools/ac-extract
php composer.phar install     # or: composer install
vendor/bin/phpunit
```

`composer.phar` is not part of the repository. Get it from
<https://getcomposer.org/download/> and check the published SHA-256.

The fixtures in `tests/fixtures/ac` are excerpts of AzerothCore scripts, see
the note there.
