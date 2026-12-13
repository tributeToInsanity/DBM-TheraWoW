# Test fixtures

## ac/

Excerpts of AzerothCore boss scripts, cut from the top of the file so that line
numbers equal those of the upstream files:

| Fixture | Upstream file | Lines |
|---|---|---|
| `boss_lord_marrowgar.cpp` | `src/server/scripts/Northrend/IcecrownCitadel/boss_lord_marrowgar.cpp` | 1-383 |
| `boss_festergut.cpp` | `src/server/scripts/Northrend/IcecrownCitadel/boss_festergut.cpp` | 1-274 |
| `boss_sindragosa.cpp` | `src/server/scripts/Northrend/IcecrownCitadel/boss_sindragosa.cpp` | 1-680 |

Source: <https://github.com/azerothcore/azerothcore-wotlk>, commit
`1aea2d10804eb0c0b94e825a394e6724bb2ecffd`. Copyright by the AzerothCore
authors, licensed under the GNU General Public License version 2 or later; the
licence header of each file is kept. The files are test input only and are not
compiled.

## dbm/

`Festergut.lua` is a small module written for the tests in the style of a DBM
boss mod. Its timer values are chosen to trigger each verdict of the timer
diff and are not the shipped ones.
