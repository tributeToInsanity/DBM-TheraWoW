# DBM for TheraWoW

A fork of [DBM-Chromiecraft](https://github.com/5Buttons/DBM-Chromiecraft) for the WoW 3.3.5a private server TheraWoW
(AzerothCore with Playerbots). Branch `therawow`. It adds:

- **DBM-Journal**: an in-game boss journal (abilities per phase and role, strategy, timers with their source) for
  Icecrown Citadel and Trial of the Crusader, with a Focus mode and arrows.
- **Boss timers that follow the AzerothCore scripts** for all twelve Icecrown Citadel encounters and the five of
  Trial of the Crusader. Every changed value names the script line it comes from. The Trial of the Crusader values
  assume a server core from mid-November 2026 or later; see "DBM-Coliseum" in `CHANGES-THERAWOW.md`.
- **Tooling** that extracts the timers from the AzerothCore sources, compares them with the DBM modules, builds the
  journal data and checks all of it against recorded fights.

| Read this | For |
|---|---|
| `CHANGES-THERAWOW.md` | what the fork changes in upstream files, open `TODO verify` points |
| `reports/timer-diff-icc.md` | every timer: AzerothCore value, DBM value, old and new value, source line |
| `tools/ac-extract/README.md` | the extraction tool in detail, journal text format |
| `docs/RECON.md` | how DBM-Chromiecraft and the AzerothCore scripts are built (phase 0 notes) |

## Installation

Requirements: a 3.3.5a client (Interface 30300). Close the client first; new addon folders are only picked up at
client start.

### With the deploy script

```sh
echo "/path/to/the/client" > tools/deploy.local     # once; or export WOW_DIR=...
tools/deploy status                                 # read-only: which folders differ from the repository
tools/deploy install                                # all addon folders
tools/deploy install --only="DBM-Core DBM-Icecrown DBM-Journal"
tools/deploy list                                   # backups
tools/deploy restore <backup id>                    # put the replaced folders back
tools/deploy restore <backup id> --savedvariables   # ... and the settings
```

`install` first copies every folder it replaces to `<client>/_backup/<date>_<time>/AddOns/`, together with the DBM
and Transcriptor SavedVariables of all accounts, and writes a `manifest` that says which folders were new and which
were replaced. It touches nothing outside `Interface/AddOns` and `_backup`.

### By hand

```sh
tools/package.sh                # dist/DBM-TheraWoW-<version>.zip, addon folders only
```

Release zips leave out DBM-Core's four retail music tracks (`--exclude 'DBM-Core/sounds/RetailSupport/MUS_*.mp3'`),
which halves the zip from 22 MB to about 10 MB. They are optional boss and dungeon music, off by default; choosing
"Anduin Part 1 B", "Anduin Part 2 B", "Nightsong" or "Invincible" in DBM's sound options then plays nothing.

Publishing a release:

```sh
git tag -a therawow-vX.Y.Z -m "..." && git push origin therawow-vX.Y.Z
tools/package.sh --exclude 'DBM-Core/sounds/RetailSupport/MUS_*.mp3' --out dist/DBM-TheraWoW-vX.Y.Z.zip
```

then create the GitHub release for the tag and attach the zip.

Back up the `DBM-*` folders in `Interface/AddOns`, delete them, and unpack the zip there.

### In game

- `/dbm` opens DBM as usual; the journal has its own panel under the options ("Boss Journal").
- `/dbmj` or a right-click on DBM's minimap icon opens the journal. `/dbmj role tank|healer|melee|ranged|auto`, `/dbmj focus on|off`,
  `/dbmj arrows on|off`, `/dbmj compact`, `/dbmj reset`.
- With ElvUI loaded the journal window and the compact panel take the ElvUI look (`DBM-Journal/UI/Skin.lua`, written
  against ElvUI 6.09). `/dbmj skin off` and a `/reload` bring back the plain look; the same switch is in the options
  panel. Without ElvUI nothing changes.
- For calibration (below) install [Transcriptor-WOTLK](https://github.com/Zidras/Transcriptor-WOTLK) as well:
  `tools/deploy install --with-transcriptor=<its Transcriptor folder>`.

## Updating from upstream

```sh
git fetch upstream
git merge upstream/main
tools/ac-extract/bin/ac-extract diff icc       # refresh reports/timer-diff-icc.md
tools/ac-extract/bin/ac-extract diff toc       # and reports/timer-diff-toc.md
lua5.1 tools/journal-test/run.lua
luacheck DBM-Journal data/generated tools/journal-test
tools/deploy install
```

DBM-Core and DBM-GUI are unchanged, and the fork's own folders (`DBM-Journal/`, `tools/`, `data/`, `reports/`,
`docs/`) do not exist upstream. Conflicts can only occur in the `DBM-Icecrown` modules listed in
`CHANGES-THERAWOW.md`. Keep the values that carry an `-- AC:` comment unless upstream changed the same line for
AzerothCore; the section "Changes against upstream" of the regenerated report shows what still differs afterwards.

When TheraWoW updates its core, pull the AzerothCore checkout (`git -C .refs/ac pull`) and run
`tools/ac-extract/bin/ac-extract all icc`. `git diff data/ac` then shows which script timers moved, and the diff
report shows which DBM modules no longer match.

## Tools

| Tool | Needs | Does |
|---|---|---|
| `tools/ac-extract/bin/ac-extract` | PHP 8.2 | `extract`, `diff`, `lua`, `journal`, `calibrate`, `all` for a raid (`icc`, `toc`); see its README |
| `tools/journal-test/run.lua` | Lua 5.1 | runs DBM-Journal headless against a stub of the 3.3.5a API, then `skin.lua` with a faked ElvUI |
| `luacheck` (`.luacheckrc`) | luacheck | static check of DBM-Journal and the generated data |
| `tools/deploy` | bash | install into the client with backup, restore, status |
| `tools/package.sh` | bash, python3 | zip of the addon folders |

```sh
tools/ac-extract/bin/ac-extract all icc           # extract + diff report + journal data
cd tools/ac-extract && php composer.phar install && vendor/bin/phpunit
lua5.1 tools/journal-test/run.lua
luacheck DBM-Journal data/generated tools/journal-test
```

`ac-extract` needs a sparse AzerothCore checkout in `.refs/ac` and the client's DBC files in `.refs/client-dbc`; its
README has the commands. Both stay out of the repository (`.gitignore`).

Journal texts live in `data/journal/<raid>/<boss>.php`. They never contain a timer value: they name the script event,
and `ac-extract journal <raid>` looks the value up and fails if the reference is stale. `DBM-Journal/Data/*.lua` is
generated; do not edit it.

## Calibration workflow

The timers come from reading the scripts. Recorded fights show whether the server really behaves that way.

1. **Record.** In `/dbm` → Options → Extra Features → "Auto Logging Toggles", tick
   "Automatically record selected content with Transcriptor" and "Do not record trash". DBM then starts Transcriptor
   at every boss pull (or with the `/dbm pull` timer) and stops it ten seconds after the kill or wipe. The same from
   chat:

   ```
   /run DBM.Options.AdvancedAutologBosses=true DBM.Options.RecordOnlyBosses=true
   ```

   The first checkbox only exists while Transcriptor is loaded. Without the second one the whole raid visit is
   recorded, which works too but makes large files.
2. **Save.** Transcriptor keeps the log in memory. It reaches the disk on logout or `/reload`.
3. **Measure.**

   ```sh
   tools/ac-extract/bin/ac-extract calibrate icc
   ```

   writes `reports/calibration-<boss>-<date>.md` for every boss that was pulled: per difficulty and ability the first
   cast and the intervals as min / median / max, next to the script values, with a verdict. A second table lists the
   creature spells that are not in the journal.
4. **Judge.** `ok` rows need nothing. For a `DIFFERS` row open the script line named in the "Source" column: usually
   the script reschedules or delays the event somewhere else, and the module or the journal reference has to follow.
   Change the module by hand, keep the `-- AC:` comment up to date, run `ac-extract diff icc`.
   One pull is an anecdote; three or more on the same difficulty are a measurement.
5. **Keep.** `ac-extract calibrate icc --write` stores the measured values in `data/calibration/icc/` and regenerates
   the journal data. The Timers tab of the journal then shows them in the "Seen" column, marked "calibrated".
   Commit the report and the data, then `tools/deploy install --only="DBM-Journal DBM-Icecrown"`.
6. **Clean up.** Transcriptor's log grows with every fight. Clear it now and then with `/ts clear` or from its
   minimap menu.

Points that were left for calibration because the scripts do not settle them are listed under "Open points" in
`CHANGES-THERAWOW.md`.

## Rules the fork follows

- Client API of 3.3.5a only (Lua 5.1, no `C_*` namespaces, no `ENCOUNTER_START`); what DBM-Core offers is used as it is.
- DBM-Core and DBM-GUI stay untouched so upstream merges stay trivial. Any exception goes into `CHANGES-THERAWOW.md`.
- A timer value is either taken from a script line (`-- AC: <file>:<line>`) or marked `TODO verify`.
- Journal texts are written for this project; nothing is copied from guides.
- Nothing from the game installation is committed. The tools read the client's SavedVariables and DBC files and write
  only to `Interface/AddOns` and `_backup`.
