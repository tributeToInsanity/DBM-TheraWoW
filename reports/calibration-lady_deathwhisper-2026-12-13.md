# Calibration: Lady Deathwhisper

Measured from 1 recorded pull (Transcriptor) and compared with the AzerothCore timers of the journal data.
All values are seconds. Regenerate with `tools/ac-extract/bin/ac-extract calibrate`.

## Pulls

| # | Log started | Difficulty | Result | Length | Stage changes |
|--:|---|---|---|--:|---|
| 1 | 2026-12-13 17:09:02 | 10N | kill | 2:38 | 1 at 0, 2 at 84.2 |

How to read the tables:

- **First**: first cast after the pull. For abilities of a later journal phase it is counted from the
  last stage change DBM announced before the cast ("after stage 2"), which is only roughly the moment
  the script switched phases. Where DBM announced none, it says "after pull" and is not compared.
- **Interval**: gap between two casts of the same creature, all pulls pooled. Gaps with a stage change
  in them are left out. "+1 skipped" is a gap of twice (or three times) the script interval: a cast in
  between did not happen, for example because an interrupt locked the spell school. It is not counted.
- Observed values are `min / median / max (samples)`; a single number means all samples agree.
- **AC** is the range the script schedules. The server holds events back while the boss is casting,
  so observed values slightly above the range are normal.
- **DIFFERS**: observed values leave the script range by more than the tolerance
  (first: 0.5 s earlier or 1.5 s later, interval: 0.5 s shorter or median 1.5 s longer). **check first**: a stage relative first cast is off by more than 2 s.

## 10N (1 pull)

| Ability | Spell | Timed by | First | First AC | Interval | Interval AC | Verdict | Source |
|---|---|---|---|---|---|---|---|---|
| Mana Barrier | 70842 | aura applied | 0 (1) |  |  |  |  |  |
| Cultist wave |  |  |  | 5 |  | 60 | not seen | `boss_lady_deathwhisper.cpp:419` |
| Dark Transformation | 70900 |  |  | 20-30 |  | 18-25 | not seen | `boss_lady_deathwhisper.cpp:423` |
| Dark Empowerment | 70901 |  |  |  |  |  | not seen |  |
| Dark Martyrdom | 70903 | cast start | 77.7 (1) |  |  |  |  |  |
| Death and Decay | 71001 | cast success | 10.6 (1) | 10 | 23.2 / 25.8 / 29.4 (4) | 22-30 | ok | `boss_lady_deathwhisper.cpp:372` |
| Dominate Mind | 71289 |  |  | 30 |  | 40-45 | not seen | `boss_lady_deathwhisper.cpp:409` |
| Berserk | 26662 |  |  | 600 |  |  | not seen | `boss_lady_deathwhisper.cpp:284` |
| Frostbolt | 71420 | cast start | 10.1 (1) after stage 2 | 10-12 | 12.1 (5) | 12 | ok | `boss_lady_deathwhisper.cpp:427` |
| Frostbolt Volley | 72905 | cast success | 20.5 (1) after stage 2 | 19-21 | 13.2 (1) +1 skipped | 13-15 | ok | `boss_lady_deathwhisper.cpp:431` |
| Touch of Insignificance | 71204 | cast success | 6.5 (1) after stage 2 | 6-9 | 7 / 7.8 / 9.1 (8) | 6-9 | ok | `boss_lady_deathwhisper.cpp:435` |
| Vengeful Shade | 71426 | summon | 13.9 (1) after stage 2 | 12-15 | 11.7 / 12.6 / 22.7 (4) | 12 | ok | `boss_lady_deathwhisper.cpp:455` |

### Other creature spells in these pulls

Not in the journal. Guardians of players (totems, treants, ghouls) show up here too.

| Spell | Name | Cast by | Timed by | Casts | First | Interval |
|--:|---|---|---|--:|---|---|
| 69972 | Shadow Bolt | Skybreaker Summoner (37148) | cast start | 37 | 1.4 (1) | 3.1 / 3.4 / 7.3 (35) |
| 69970 | Lightning Bolt | Skybreaker Luminary (37016), Kor'kron Oracle (37031) | cast start | 78 | 1.7 (1) | 3.1 / 3.9 / 7.6 (74) |
| 71254 | Shadow Bolt | Lady Deathwhisper (36855) | cast start | 30 | 2 (1) | 2.1 / 2.2 / 6.5 (29) |
| 69926 | Earth Shield | Kor'kron Oracle (37031), Skybreaker Luminary (37016) | cast success | 9 | 3.7 (1) | 20.5 / 27.6 / 54.3 (5) |
| 69958 | Healing Wave | Kor'kron Oracle (37031), Skybreaker Luminary (37016) | cast start | 14 | 3.8 (1) | 13 / 17.1 / 20.4 (10) |
| 69973 | Incinerate | Skybreaker Summoner (37148) | cast start | 14 | 4.5 (1) | 6 / 11 / 15.6 (12) |
| 69923 | Chain Heal | Kor'kron Oracle (37031), Skybreaker Luminary (37016) | cast start | 13 | 8.4 (1) | 12.8 / 17.8 / 57.9 (9) |
| 69969 | Curse of Doom | Skybreaker Summoner (37148) | cast success | 8 | 13.1 (1) | 15.3 / 18.2 / 24 (6) |
| 70659 | Necrotic Strike | Cult Fanatic (37890) | cast success | 2 | 15.5 (1) |  |
| 67767 | Frost Fever | Cult Adherent (37949) | cast success | 3 | 16.4 (1) | 59.1 (1) * |
| 70594 | Deathchill Bolt | Cult Adherent (37949) | cast start | 2 | 19.5 (1) | 61.1 (1) * |
| 70670 | Shadow Cleave | Cult Fanatic (37890) | cast success | 1 | 21.3 (1) |  |
| 71237 | Curse of Torpor | Cult Adherent (37949) | cast start | 2 | 21.5 (1) | 57.6 (1) * |
| 47468 | Claw | Army of the Dead Ghoul (24207) | cast success | 11 | 146.9 (1) | 6.8 / 8.3 / 8.6 (3) |
