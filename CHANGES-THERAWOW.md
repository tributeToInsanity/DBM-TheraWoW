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
| `TheFrozenThrone/LichKing.lua` | Phase timers from the script. Vile Spirits after the heroic room is computed (`vileSpiritDue`). `mod:ValkyrWave()` also runs from the combat log. New Shockwave announce. | Script values; the unit event only fires for a targeted or focused boss. |
| `Trash.lua` | Decimate (Stinky, Precious) 20-25 s. | Script value. |

Not changed on purpose: `TheLowerSpire/LordMarrowgar.lua` (all values already match), Putricide's transition timers,
the Gunship "Below Zero" timer and Lana'thel's timers after the air phase. These depend on movement or health and need
a Transcriptor log first: record the fight and run `tools/ac-extract/bin/ac-extract calibrate icc` (see "Calibration
workflow" in `README-THERAWOW.md`).

### Open points (`TODO verify` in the code)

- Deathwhisper: which of the three Vengeful Shade events fires on TheraWoW.
- Valithria: offset between DBM's pull and the start of the summon timers (first waves expected at 65 s, 70 s, 90 s).
- Sindragosa: whether the air phase casts 69712 (Ice Tomb) and 69846 (Frost Bomb) show up in the combat log.
- Lich King: first Soul Shriek of a Raging Spirit (12-15 s) and first Enrage of a Shambling Horror (11-19 s).
- Lana'thel: Swarming Shadows after Incite Terror.

Two `MISMATCH` rows remain in the report and are not errors: Kinetic Bomb (the 10-player value is chosen at run time,
which the report cannot evaluate) and Sindragosa's Frost Breath / Blistering Cold (matched by name to Rimefang's breath
and to the Icy Grip timer, which runs 1 s ahead of Blistering Cold by design).

## Root files

- `.luacheckrc`: new, 3.3.5a globals for `luacheck DBM-Journal data/generated tools/journal-test`.
- `README-THERAWOW.md`, `CHANGES-THERAWOW.md`: new. Upstream's `README.md` is unchanged.
- `.gitignore`: new entries for `.refs/`, `dist/`, `tools/deploy.local` and the Composer and PHPUnit files of `tools/ac-extract`.

## Merging upstream

```sh
git fetch upstream
git merge upstream/main
tools/ac-extract/bin/ac-extract diff icc     # refresh the report
lua5.1 tools/journal-test/run.lua
```

Conflicts can only occur in the `DBM-Icecrown` files above. Keep the `-- AC:` values unless upstream changed the same
line for AzerothCore; the report shows afterwards what still differs from upstream.
