# Changes against upstream (TheraWoW fork)

Branch `therawow`, based on `upstream/main` of DBM-Chromiecraft. This file lists what the fork changes in files that
upstream owns, so a merge conflict can be judged quickly. New folders (`DBM-Journal/`, `tools/`, `data/`, `reports/`,
`docs/`) never conflict and are not listed.

## DBM-Core and DBM-GUI

No changes.

- The Boss Journal options panel is added from `DBM-Journal/Options.lua` through `DBM:RegisterOnGuiLoadCallback` and
  `DBM_GUI:CreateNewPanel`.
- Focus mode uses the option switches DBM already has (`mod.Options[...]`, checked by every announce, special warning
  and timer). It needs no hook. See the header of `DBM-Journal/Focus.lua` for how switches are recorded and put back.
- Arrows use `DBM.Arrow:ShowRunTo` / `ShowRunAway` / `Hide` / `IsShown`.
- The right-click on DBM's minimap icon is added from `DBM-Journal/Minimap.lua`: it wraps `OnClick` and `OnTooltipShow`
  of the LibDataBroker launcher "DBM" that `DBM-Core/modules/MinimapButton.lua` registers. Left-click, Alt+right-click
  and Shift-clicks still reach DBM's own handler.

## DBM-Icecrown

Timer values follow the AzerothCore scripts. Every changed value carries a comment `-- AC: <file>:<line>`; the old
value is kept in the comment (`Was ...`) and upstream's own note, if there was one, after `Upstream note:`.

**The full list with old value, new value and source is generated: `reports/timer-diff-icc.md`, section "Changes
against upstream".** Regenerate it with `tools/ac-extract/bin/ac-extract diff icc` after every change or merge.

What changed besides plain values:

| File | Change | Why |
|---|---|---|
| `TheLowerSpire/Deathwhisper.lua` | New timers: Death and Decay, Frostbolt (phase 2). `mod:SummonSpirit()` is called from `SPELL_CAST_SUCCESS 71363`, `SPELL_SUMMON 71426` and the unit event. Unit event also on `target focus`. | AzerothCore sends no boss frame for her, so `boss1` handlers never run. |
| `TheLowerSpire/GunshipBattle.lua` | Mage yell matched as plain text. | The text contains a hyphen (Lua pattern character). |
| `TheLowerSpire/Deathbringer.lua` | `UNIT_HEALTH` also on `target focus mouseover`. Scent of Blood warning throttled. | No boss frame. Every living Blood Beast casts it. |
| `ThePlagueworks/Festergut.lua` | Inhale Blight is a fixed 34 s timer, derived from the cast after Pungent Blight. New Vile Gas timer incl. the push-back by Gas Spore. Dead `boss1` unit event removed. | Script values; no boss frame. |
| `ThePlagueworks/Rotface.lua` | New Mutated Infection timer that shortens over time in 25-player mode. | Was missing. |
| `ThePlagueworks/Putricide.lua` | Malleable Goo also on spell 70852, throttled. Unit events also on `target focus (mouseover)`. | AzerothCore casts 70852 once per target; no boss frame. |
| `TheCrimsonHall/BPCouncil.lua` | Pull timer 14 s. Conjure Flame depends on the previous cast. `mod:KineticBomb()` and `mod:GlitteringSparks()` also run from `SPELL_CAST_SUCCESS`. | Script values; combat log as second source. |
| `TheCrimsonHall/Lanathel.lua` | New Delirious Slash timer, first Blood Bolt timer, Swarming Shadows 30 s. | Script values. |
| `FrostwingHalls/Valithria.lua` | Add waves computed from the summon timer auras (`waveInterval`). Portals also from `SPELL_CAST_SUCCESS 72224 72480`. | Upstream values were measured on another server and do not fit the script. |
| `FrostwingHalls/Sindragosa.lua` | First casts from the script. Icy Grip repeats only in the last phase. New Frost Bomb count timer and announce. Unit events also on `target focus (mouseover)`; `UNIT_TARGET` checks the creature id. | Script values; no boss frame. |
| `TheFrozenThrone/LichKing.lua` | Phase timers from the script. Vile Spirits after the heroic room is computed (`vileSpiritDue`). `mod:ValkyrWave()` also runs from the combat log. New Shockwave announce. Defile and Val'kyr timers correct each other in phase 2: a wave pushes a Defile that is due within 4 s (10 man) / 5 s (25 man) back to that, a Defile cast pushes a wave that is due within 5 s back to 5 s. | Script values; the unit event only fires for a targeted or focused boss. The script keeps Defile and the Val'kyrs apart (`boss_the_lich_king.cpp:1098-1115`, `:1149-1152`). |
| `Trash.lua` | Decimate (Stinky, Precious) 20-25 s. Precious' zombies 20-25 s instead of a fixed 20 s. | Script values. |

Not changed on purpose: `TheLowerSpire/LordMarrowgar.lua` (all values already match), Putricide's transition timers,
the Gunship "Below Zero" timer and Lana'thel's timers after the air phase. These depend on movement or health and need
a Transcriptor log first: record the fight and run `tools/ac-extract/bin/ac-extract calibrate icc` (see "Calibration
workflow" in `README-THERAWOW.md`).

### Open points (`TODO verify` in the code)

- Valithria: offset between DBM's pull and the start of the summon timers (first waves expected at 65 s, 70 s, 90 s).
- Sindragosa: whether the air phase casts 69712 (Ice Tomb) and 69846 (Frost Bomb) show up in the combat log.
- Lich King: first Soul Shriek of a Raging Spirit (12-15 s) and first Enrage of a Shambling Horror (11-19 s). The
  Defile / Val'kyr corrections follow the script but have not been seen in a fight yet.
- Lana'thel: Swarming Shadows after Incite Terror.

Rows of the report that have no DBM timer are classified by hand in `tools/ac-extract/config/raids/icc.php` (`triage`,
see "Triage" in `tools/ac-extract/README.md`): `tracked` when DBM follows the ability another way, `no timer` when
there should be none. The summary counts under "DBM missing" and "unparsed" only what is still open; for Icecrown
Citadel that is nothing. The `MISMATCH` rows that remain are artefacts of the comparison and say so in their notes:
Kinetic Bomb (the 10-player value is chosen at run time), Blistering Cold (its timer counts down to Icy Grip, 1 s
earlier) and Rimefang's Frost Breath (matched by name to Sindragosa's timer).

## DBM-Coliseum

Same rules as for `DBM-Icecrown`; the generated list is `reports/timer-diff-toc.md`.

**Which script these values belong to.** AzerothCore retimed every Trial of the Crusader script in October and
November 2026 ("Align ... timers with sniffs": PRs #28337, #28437, #28438, #28523, #28525, #28535). Upstream
DBM-Chromiecraft still carries the values of the script before that. The fork follows the current script, which the
mod-playerbots fork of AzerothCore also contains. Which core TheraWoW runs is not known, so **these modules are right
only if the server's core is newer than mid-November 2026**. To find out: record one pull and run
`tools/ac-extract/bin/ac-extract calibrate toc`. Quick tell without a log: on the new script Jaraxxus casts his first
Fel Lightning 6-8 s after the pull, on the old one after 10-15 s. Each boss is one commit
(`git log --oneline -- DBM-Coliseum`), so a single module can be put back with `git revert <commit>`.

| File | Change |
|---|---|
| `NorthrendBeasts.lua` | Gormok's timers count from his attack, 24.15 s after the intro yell (`GORMOK_ATTACK`), not from DBM's pull time: the raid is in combat as soon as the gate opens. Impale 11 s, Stomp 16 / 21 s, Snobold 23.5 / 21 s. The worm cycle follows the Submerge and Emerge casts in the combat log (`startWormTimers`, `WormEmerged`), with fallbacks if they are not logged; the sync-based code (`WormsSynced`, `WormsCheckEmerge`) and the Acid / Fire Spit handlers are gone. Icehowl: new Whirl timer, Breath and Crash values after the attack, after Frothing Rage and after the daze. |
| `Jaraxxus.lua` | All ability timers as ranges from the script. New Fel Fireball timer. The 5 s push-back after Nether Power is removed (the script no longer delays its events there). |
| `Champions.lua` | Death Grip 35 s, Disengage 20 s, Heroism / Bloodlust 600 s. These are minimum gaps; the champion AI decides when to cast. |
| `Twins.lua` | Combat start 12.5 s after the yell. New Twin Spike timers (21 s, first 11-16 s) and, on heroic, Touch of Light / Darkness timers (45 s, first 16 s). |
| `Anub'arak.lua` | Emerge 66.3 s. Burrower, Shadow Strike, Freezing Slash and Submerge values for the pull and for each emerge. Penetrating Cold lasts 18 s (Spell.dbc); new Penetrating Cold cooldown timer. Shadow Strike is one timer for the raid instead of one per Nerubian. |

Open points (`TODO verify` in the code):

- Northrend Beasts: whether the worms' Submerge (66936, 66948) and Emerge (66947, 66949) casts show up in the combat
  log, and how long the emerge animation takes (3.65 s mobile / 4.1 s stationary assumed). Without them the fallbacks
  run: 52 s to the submerge, 12 s to the emerge.
- Jaraxxus: on a core older than November 2026 the push-back after Nether Power is needed again.
- Twins: the 12.5 s to combat start are added up from the instance script.

One row of the report is left open on purpose: Icehowl's Ferocious Butt (tank stun every 14-17 s) has no timer in
upstream either. The remaining `MISMATCH` (Penetrating Cold) is an artefact: the script has two repeat values and the
module uses both.

## Root files

- `.luacheckrc`: new, 3.3.5a globals for `luacheck DBM-Journal data/generated tools/journal-test`.
- `README-THERAWOW.md`, `CHANGES-THERAWOW.md`: new.
- `README.md`: a TheraWoW section (download, Boss Journal guide) is put in front of upstream's text, which is
  unchanged below the `---` line. On a merge conflict keep both parts.
- `.gitignore`: new entries for `.refs/`, `dist/`, `tools/deploy.local` and the Composer and PHPUnit files of `tools/ac-extract`.

## Merging upstream

```sh
git fetch upstream
git merge upstream/main
tools/ac-extract/bin/ac-extract diff icc     # refresh the reports
tools/ac-extract/bin/ac-extract diff toc
lua5.1 tools/journal-test/run.lua
```

Conflicts can only occur in the `DBM-Icecrown` and `DBM-Coliseum` files above. Keep the `-- AC:` values unless
upstream changed the same line for AzerothCore; the reports show afterwards what still differs from upstream. A
"Stale triage entries" section in a report means an entry of the raid config no longer applies after the merge.
