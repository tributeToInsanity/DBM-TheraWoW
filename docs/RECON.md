# Phase 0 recon: DBM-Chromiecraft vs. AzerothCore for Icecrown Citadel (TheraWoW)

Date: 2026-12-13. Scope: ICC 10/25, normal and heroic. Nothing in the game installation was modified.

Sources and the revisions they were read at:

| Source | Location | Revision |
|---|---|---|
| DBM-Chromiecraft (base of this fork) | repo root, remote `upstream` | `2496d775` (2026-12-05), `DBM.Revision` 20261204215117, version string `10.1.13 alpha` |
| AzerothCore upstream | `.refs/ac` | `1aea2d10` (2026-12-13) |
| mod-playerbots AzerothCore fork, branch `Playerbot` | `.refs/ac-playerbot` | `03fe7958` (2026-12-04) |
| Transcriptor-WOTLK | `.refs/transcriptor` | `bb4bf5b1` (2025-10-22) |
| 3.3.5a FrameXML export (`wowgaming/3.3.5-interface-files`) | `.refs/framexml` | `d0339b17` |
| Stock client DBCs extracted from the installation | `.refs/client-dbc` | from `patch-enUS-3.MPQ` and older |
| Game installation | `/mnt/d/Games/TheraWoW` | read-only |

`.refs/` is excluded through `.git/info/exclude` and is never committed.

## 0. Key findings

1. **The client is a stock 3.3.5a (12340) client and no custom patch touches spell data.** Spell IDs, tooltips, cast times and durations on the client are Blizzard's. Timers are decided by the server alone.
2. **The ICC scripts of upstream AzerothCore and the playerbots fork are byte-identical** at the revisions above. One extraction serves both.
3. **DBM-Chromiecraft already received an AzerothCore pass on all twelve ICC modules** (upstream commits of 2026-11-05/06). The remaining differences are listed in section 4: 38 abilities with a flagged timer mismatch and 28 timed abilities without a DBM timer.
4. **The main structural cause of warnings that never fire is the `boss1` unit.** AzerothCore sends encounter frames in ICC only for the Gunship, the Blood Prince Council and Valithria. The modules for Deathwhisper, Saurfang, Festergut, Putricide and Sindragosa register `UNIT_HEALTH boss1`, `UNIT_TARGET boss1` or `UNIT_SPELLCAST_SUCCEEDED boss1`, and DBM-Core drops unit events for units that are not registered. Those handlers are dead on AzerothCore (section 4.0).
5. **Yell and emote triggers are fine.** Every yell string the ICC boss modules match on exists verbatim in AzerothCore's `creature_text`. The one exception is a trash trigger (`SindragosaEvent`, punctuation differs).
6. **No DBM is installed right now.** `Interface/AddOns` has no `DBM-*` folder. The SavedVariables show that the last DBM run was Zidras' DBM-Warmane at revision 20260816213747. There are no saved variables for `DBM-Icecrown`, no `Transcriptor.lua` and no `WoWCombatLog.txt`, so there is no calibration data yet.
7. **The companion addon exposes which group members are bots, and nothing about scaling or the ICC buff.** Roles are derived client-side by the companion (tank aura, then talents).
8. **Tooling for the later phases is missing on this machine:** no `php`, `composer`, `lua` or `luacheck`. Docker is available. See section 7.

## 1. Structure of DBM-Chromiecraft

### 1.1 Addon layout

| Addon | Role |
|---|---|
| `DBM-Core` | Engine: mod registry, combat detection, scheduler, announces, special warnings, timers, sync, options. `DBM-Core/DBM-Core.lua` (12,125 lines) plus `modules/` and the frames `DBM-Arrow.lua`, `DBM-RangeCheck.lua`, `DBM-InfoFrame.lua`, `DBM-BossHealth.lua`. Depends on `DBM-StatusBarTimers`. |
| `DBM-StatusBarTimers` | Bar rendering (`DBT`). |
| `DBM-GUI` | Options UI, load on demand (`DBM:LoadGUI()`, `DBM-Core.lua:1845`). |
| `DBM-<Raid>` | Boss modules, load on demand by zone. For ICC: `DBM-Icecrown`. |

A boss module addon is recognized by its TOC (`DBM-Icecrown/DBM-Icecrown.toc`):

- `## X-DBM-Mod: 1`, `## LoadOnDemand: 1`, `## RequiredDeps: DBM-Core`
- `## X-DBM-Mod-MapID: 605` and `## X-DBM-Mod-LoadZone: Icecrown Citadel` decide when the addon is loaded.
- `## X-DBM-Mod-SubCategories: The Lower Spire, The Plagueworks, ...` are the sub tabs. The third argument of `DBM:NewMod` selects one.
- `## SavedVariables: DBMIcecrown_AllSavedVars` holds the module options. `## SavedVariablesPerCharacter: DBMIcecrown_SavedStats` holds kill and wipe statistics. The names are derived from the addon name (`DBM-Core.lua:2416-2418`).

### 1.2 Anatomy of a boss module

| Concern | API (all verified in `DBM-Core/DBM-Core.lua`) |
|---|---|
| Creation | `DBM:NewMod(name, modId, modSubTab, instanceId)` (`:6779`). `mod:SetRevision`, `mod:SetCreatureID(...)` (`:11788`), `mod:SetEncounterID(...)` (`:11816`, informational on 3.3.5a because `ENCOUNTER_START` does not exist), `mod:SetUsedIcons(...)`, `mod:SetHotfixNoticeRev`, `mod:SetMinSyncRevision`. |
| Combat detection | `mod:RegisterCombat(type, ...)` (`:11709`). Type `"combat"`: on `PLAYER_REGEN_DISABLED` DBM scans the group's targets for the creature ID at once, after 0.5 s and after 2 s (`:4545-4580`). The same type also starts on `INSTANCE_ENCOUNTER_ENGAGE_UNIT` when a `bossN` unit carries the creature ID (`:4624`). Types `"yell"`, `"emote"`, `"combat_yell"` take localized strings and are matched in `DBM:CHAT_MSG_MONSTER_YELL` (`:4705`). All twelve ICC modules use `"combat"`. |
| Kill detection | Death of the registered creature (`DBM:UNIT_DIED`, `:6107`), or `mod:RegisterKill("yell", L.X)` (`:11757`); the Gunship uses the yell variant. |
| Start and end hooks | `mod:OnCombatStart(delay)` and `mod:OnCombatEnd(wipe)`. `delay` is the time already elapsed when the pull was detected; first timers are started as `timer:Start(n - delay)`. |
| Events | `mod:RegisterEventsInCombat("SPELL_CAST_START 69057 70826", "UNIT_HEALTH boss1", ...)`. Combat log sub-events take a spell ID filter and call `mod:SPELL_CAST_START(args)` with `args.spellId`, `args.sourceName`, `args.destName`, `args.sourceGUID`, `args:IsSpellID(...)`, `args:IsPlayer()`. Unit events take a unit filter; without one they must be registered as `UNIT_X_UNFILTERED`. `mod:RegisterShortTermEvents(...)` and `mod:UnregisterShortTermEvents()` add and drop events during a fight. |
| Timers | `mod:NewCDTimer`, `NewNextTimer`, `NewVarTimer`, `NewCastTimer`, `NewBuffActiveTimer`, `NewBuffFadesTimer`, `NewTargetTimer`, `NewPhaseTimer`, `NewAddsTimer`, `NewRPTimer`, `NewAchievementTimer`, each also as `...CountTimer` (`:10985-11150`); `NewBerserkTimer` (`:11219`), `NewCombatTimer` (`:11238`), free-form `NewTimer` (`:10804`). Shared argument order: `(timer, spellId, timerText, optionDefault, optionName, colorType, texture, inlineIcon, keep, countdown, countdownMax, r, g, b, requiresCombat, isPriority)` (`:10866`). `timer` may be a variance string such as `"v13-16"`. Methods: `Start(t, ...)`, `Stop`/`Cancel`, `Restart`, `Update(elapsed, total)`, `AddTime`, `RemoveTime`, `Pause`, `Resume`, `Schedule`, `GetRemaining`, `IsStarted`. |
| Announces | `mod:NewSpellAnnounce`, `NewTargetAnnounce`, `NewTargetNoFilterAnnounce`, `NewCastAnnounce`, `NewSoonAnnounce`, `NewCountAnnounce`, `NewStackAnnounce`, `NewPhaseAnnounce`, `NewAnnounce` and others, built by `newAnnounce(self, announceType, spellId, color, icon, optionDefault, optionName, castTime, preWarnTime, soundOption, noFilter)` (`:8465`). Methods: `Show(...)`, `CombinedShow(delay, name)`, `Schedule(t, ...)`, `Cancel`, `Play(voice)`. |
| Special warnings | `mod:NewSpecialWarning<Type>` with types such as `Spell`, `You`, `Target`, `Run`, `GTFO`, `MoveAway`, `MoveTo`, `Interrupt`, `Dispel`, `Taunt`, `Defensive`, `Stack`, `Switch`, `Adds`, `Soak`, `Dodge`, `LookAway`, built by `newSpecialWarning(self, announceType, spellId, stacks, optionDefault, optionName, optionVersion, runSound, hasVoice, difficulty)` (`:9605`). Methods: `Show(...)`, `Play(voice)`, `Schedule`, `Cancel`, `CombinedShow`. |
| Yells and sounds | `mod:NewYell`, `NewYellMe`, `NewFadesYell`, `NewShortYell`, `NewPosYell` and variants; `mod:NewSound(spellId)`. |
| Module options | Every timer, announce and special warning registers its own boolean option. The option key encodes type and spell ID, for example `Timer18435cd2`, `announce17646soon`, `SpecWarn18431spell`. Extra options: `mod:AddBoolOption(name, default, cat)` (`:11257`), `AddSetIconOption`, `AddRangeFrameOption`, `AddInfoFrameOption`, `AddArrowOption(name, spellId, default, isRunTo)` (`:11428`), `AddDropdownOption`, `AddSliderOption`. Defaults can be role flags such as `"Tank"`, `"Healer"`, `"Ranged"`, `"Healer|RaidCooldown"` (resolved by `mod:GetRoleFlagValue`, `:7253`). Values live in `mod.Options` and are saved as `DBMIcecrown_AllSavedVars[<"Global" or char-realm>][<modName>][<profile number>]`. |
| Module state | `mod.vb.*` (synced variables), `mod:SetStage(n)` / `mod:GetStage()` (`:6914`), `mod:IsDifficulty("normal10", "normal25", "heroic10", "heroic25")` (`:6978`), `mod:IsHeroic()`, `mod:IsNormal()`, `mod:IsTank()`, `mod:IsHealer()`, `mod:IsMelee()`, `mod:IsRanged()`, `mod:AntiSpam(time, id)`, `mod:Schedule(t, f, ...)`, `mod:ScheduleMethod`, `mod:Unschedule`, `mod:SetIcon(name, icon)`, `mod:BossTargetScanner(...)`. |
| Localization | `DBM-Icecrown/localization.<lang>.lua`. Per module: `L = DBM:GetModLocalization("<modName>")` (`modules/objects/Localization.lua:107`), then `L:SetGeneralLocalization{name=...}`, `L:SetTimerLocalization{...}`, `L:SetWarningLocalization{...}`, `L:SetOptionLocalization{...}`, `L:SetMiscLocalization{...}`. Inside the module, `local L = mod:GetLocalizedStrings()` (`:12122`) returns the misc strings, which is where yell and emote triggers live. |

### 1.3 Annotated example: `DBM-Icecrown/TheLowerSpire/LordMarrowgar.lua`

Shortened; line numbers refer to the file.

```lua
local mod = DBM:NewMod("LordMarrowgar", "DBM-Icecrown", 1)   -- :1  name, addon, sub tab 1 (The Lower Spire)
local L   = mod:GetLocalizedStrings()                        -- :2  misc strings from localization.<lang>.lua

mod:SetRevision("20261105120000")                            -- :4  module revision, used for sync and update nags
mod:SetCreatureID(36612)                                     -- :5  pull and kill detection key
mod:SetEncounterID(845)                                      -- :6  DungeonEncounter id, not used for detection on 3.3.5a
mod:SetUsedIcons(1, 2, 3, 4, 5, 6, 7, 8)                     -- :7

mod:RegisterCombat("combat")                                 -- :11 PLAYER_REGEN_DISABLED scan for npc 36612

mod:RegisterEventsInCombat(                                  -- :13 combat log filters, active only during the fight
	"SPELL_AURA_APPLIED 69076",
	"SPELL_AURA_REMOVED 69065 69076",
	"SPELL_CAST_START 69057 70826 72088 72089 73144 73145 69076",
	"SPELL_SUMMON 69062 72669 72670"
)

local preWarnWhirlwind  = mod:NewSoonAnnounce(69076, 3)                    -- :22 normal announce, colour 3
local warnBoneSpike     = mod:NewCastAnnounce(69057, 2)                    -- :23
local specWarnWhirlwind = mod:NewSpecialWarningRun(69076, nil, nil, nil, 4, 2)  -- :27 special warning, sound 4, voice version 2
local timerBoneSpike    = mod:NewCDTimer(15, 69057, nil, nil, nil, 1, nil, DBM_COMMON_L.DAMAGE_ICON, true)  -- :29 15 s CD, "keep" bar
local timerWhirlwindCD  = mod:NewCDTimer(90, 69076, nil, nil, nil, 2, nil, DBM_COMMON_L.MYTHIC_ICON)        -- :30
local timerWhirlwind    = mod:NewBuffActiveTimer(20, 69076, nil, nil, nil, 6)                               -- :31
local berserkTimer      = mod:NewBerserkTimer(600)                         -- :39 (the file keeps a Warmane realm switch here)

mod:AddSetIconOption("SetIconOnImpale", 72669, true, 0, {8, 7, 6, 5, 4, 3, 2, 1})  -- :41 extra module option

function mod:OnCombatStart(delay)                            -- :45 first casts, measured from the pull
	preWarnWhirlwind:Schedule(40 - delay)
	timerWhirlwindCD:Start(45 - delay)
	timerBoneSpike:Start(10 - delay)                         -- :48 already carries "-- AC: 10-15s"
	berserkTimer:Start(-delay)
	self:RegisterShortTermEvents(                            -- :50 high-volume events only while fighting
		"SPELL_PERIODIC_DAMAGE 69146 70823 70824 70825",
		"SPELL_PERIODIC_MISSED 69146 70823 70824 70825"
	)
end

function mod:OnCombatEnd()                                   -- :56
	self:UnregisterShortTermEvents()
end

function mod:SPELL_CAST_START(args)                          -- :89 repeats are restarted from combat log events
	if args:IsSpellID(69057, 70826, 72088, 72089) then
		warnBoneSpike:Show()
		timerBoneSpike:Start()                               -- restarts the 15 s CD from the cast
	elseif args.spellId == 69076 then
		preWarnWhirlwind:Schedule(85)
		timerWhirlwindCD:Start()
	end
end

function mod:SPELL_AURA_APPLIED(args)                        -- :60 difficulty branch
	if args.spellId == 69076 then
		specWarnWhirlwind:Show()
		specWarnWhirlwind:Play("justrun")
		if self:IsDifficulty("normal25", "heroic25") then
			timerWhirlwind:Show(30)                          -- :65 "-- AC: 30s on 25-man, 20s on 10-man"
		else
			timerWhirlwind:Show()
		end
	end
end
```

The pattern for every module is the same: first casts are started in `OnCombatStart` relative to the detected pull, and repeats are restarted from the combat log event of the previous cast. A timer is therefore only as good as (a) the first value, (b) the repeat value and (c) the event it is anchored to. An ability whose cast produces no usable combat log event has no anchor, and its bar runs out without a refresh.

## 2. Extension points for a separate addon

All of the following are public and need no change to DBM-Core or DBM-GUI.

### 2.1 Callbacks

`DBM:RegisterCallback(event, func)` (`DBM-Core.lua:1574`), `DBM:UnregisterCallback(event, func)` (`:1583`), `DBM:IsCallbackRegistered(event, func)` (`:1563`). The callback receives the event name first, then the arguments. Calls are wrapped in `pcall`.

| Event | Arguments after the event name | Fired at |
|---|---|---|
| `DBM_Pull` | `mod, delay, synced, startHp` | `:5026` |
| `DBM_Kill` / `DBM_Wipe` | `mod` | `:5383` / `:5324` |
| `DBM_SetStage` | `mod, modId, stage, stageTotality` | `:6929` |
| `DBM_TimerBegin` | `id, msg, timer, icon, simpType, spellId, colorId, modId, keep, fade, name, guid, timerCount, isPriority, type, hasVariance, maxTimer, isBarEnabled` | `:10389`, fired even if the bar is disabled by options |
| `DBM_TimerStart` | same as `DBM_TimerBegin` | `:10391`, only if the bar is enabled |
| `DBM_TimerStop` | `id` (and `guid` in one path) | `:10229`, `:10522`, `:10539`, `:10712` |
| `DBM_TimerUpdate` | `id, elapsed, total` | `:10620`, `:10672`, `:10709` |
| `DBM_TimerPause` / `DBM_TimerResume` | `id` | `:10726` / `:10750` |
| `DBM_TimerFadeUpdate` | `id, spellId, modId, fade, name` | `:10435` ff. |
| `DBM_Announce` | `message, icon, type, spellId, modId, isSpecialWarning` | `:8349` (announce), `:9425` (special warning) |
| `DBM_PlaySound`, `DBM_UpdateZone`, `DBM_raidJoin`, `DBM_raidLeave`, `DBM_partyJoin`, `DBM_partyLeave`, `DBM_MusicStart`, `DBM_MusicStop`, `DBM_Debug` | see source | various |

For the journal this means: `DBM_Pull`, `DBM_Kill` and `DBM_Wipe` give the encounter state with the mod object (`mod.id`, `mod.creatureId`), `DBM_SetStage` gives phase changes where a module calls `SetStage`, and `DBM_TimerStart`/`DBM_TimerStop` allow recording observed timers in game.

### 2.2 Arrow

`DBM.Arrow` (`DBM-Core/DBM-Arrow.lua`):

- `DBM.Arrow:ShowRunTo(x, y, distance, time, _, _, title)` and `DBM.Arrow:ShowRunAway(x, y, distance, time, _, _, title)` (`:230`, `:234`, both call `show`, `:195`). `x, y` are map fractions between 0 and 1 of the current dungeon map level, because they are compared directly with `GetPlayerMapPosition("player")` (`:149-171`). Passing a string as `x` targets a player: `ShowRunTo(playerName, hideDistance, hideTime)`.
- `DBM.Arrow:ShowStatic(angle, time)` (`:239`), `DBM.Arrow:Hide()` (`:258`), `DBM.Arrow:IsShown()` (`:254`).
- The distance display needs the map size, which `DBM:GetMapSize()` (`:6719`) takes from `DBM:RegisterMapSize`. All eight ICC map levels are registered (`DBM-RangeCheck.lua:192-201`).
- Module-level option: `mod:AddArrowOption(name, spellId, default, isRunTo)` (`:11428`).

The journal schema (`arrow = { mode = "away"|"to", target = "spot"|"player", x, y }`) maps one to one onto this API. Fixed spots need the correct map level to be current, so the Phase 3 code has to call `SetMapToCurrentZone()` first.

### 2.3 Options panel in DBM-GUI

DBM-GUI is load on demand, so a panel is registered through `DBM:RegisterOnGuiLoadCallback(func, sort)` (`DBM-Core.lua:1880`). The callback runs once, the first time the GUI is opened. `DBM-SpellTimers/SpellTimers.lua:273` is the in-repo precedent for a separate addon doing exactly this.

Inside the callback:

- `DBM_GUI:CreateNewPanel(frameName, frameType, showSub, _, displayName)` (`DBM-GUI/modules/PanelPrototype.lua:619`) with `frameType = "option"` creates a top-level entry. An existing category can be used as parent, for example `DBM_GUI.Cat_General:CreateNewPanel("Journal", "option")`. The categories are `DBM_GUI.Cat_General`, `Cat_Alerts`, `Cat_Timers`, `Cat_Filters`, `Cat_Frames`.
- `panel:CreateArea(name)` (`:520`) returns an area with `CreateCheckButton(name, autoplace, textLeft, dbmvar, dbtvar, mod, modvar, globalvar, isTimer)` (`:336`), `CreateSlider(text, low, high, step, width)` (`:190`), `CreateEditBox` (`:227`), `CreateButton` (`:137`), `CreateText` (`:118`), `CreateLine` (`:246`). Dropdowns come from `DBM_GUI:CreateDropdown(title, values, vartype, var, callfunc, width, height, parent)` (`DBM-GUI_DropDown.lua:262`).

Result: the journal options can live inside DBM-GUI without touching DBM-GUI. A fallback to Interface Options is not required.

### 2.4 What Focus mode can build on

Every announce, special warning and timer checks `self.mod.Options[self.option]` before it shows (`DBM-Core.lua:8264`, `:8363`, `:9299`, `:9440`, `:10175`). The objects are reachable from the mod (`mod.timers`, `mod.announces`, `mod.specwarns`) and each carries `spellId` and `option`. Existing global filters: `DBM.Options.DontShowBossAnnounces`, `DontShowBossTimers`, `DontShowSpecialWarningText`, `SpamSpecRole<type>` for special warning types, `FilterTankSpec`.

So Focus mode needs no core hook. It can compute, per mod, which option keys belong to abilities tagged for the player's role or flagged `important`, and switch the others off. The open design point is persistence: `mod.Options` is the saved table, so the journal has to keep a snapshot of the user's own values and restore them when Focus mode is turned off (also after a reload). The alternative is a dedicated DBM profile for Focus mode through `DBM:CreateProfile` / `DBM:ApplyProfile`. I will propose one of the two at the start of Phase 3.

### 2.5 Client events for the compact panel

Checked against the 3.3.5a FrameXML export:

- `INSTANCE_ENCOUNTER_ENGAGE_UNIT` and the units `boss1` to `boss4` exist (`TargetFrame.lua:4`, `:158`, `:933`, `TargetFrame.xml:697`).
- On AzerothCore the event only fires where the script calls `SendEncounterUnit`. In ICC that is the Gunship (`boss_icecrown_gunship_battle.cpp:841-844`), the Blood Princes (`boss_blood_prince_council.cpp:268`, `:532`, `:823`) and Valithria (`boss_valithria_dreamwalker.cpp:317`).

The compact panel therefore has to open on `PLAYER_TARGET_CHANGED` (creature ID from `UnitGUID("target")`) and on the `DBM_Pull` callback. `INSTANCE_ENCOUNTER_ENGAGE_UNIT` is only a third, partial trigger.

## 3. ICC bosses in AzerothCore

All twelve encounters live in `src/server/scripts/Northrend/IcecrownCitadel/`. In the tables below, AC references such as `:128` are lines of the boss script named in the subsection header, at upstream revision `1aea2d10`. Times are seconds. `RAID_MODE(a, b, c, d)` means 10N, 25N, 10H, 25H.

Common points:

- Every boss uses `EventMap` (`events.ScheduleEvent`, `RescheduleEvent`, `Repeat`) with chrono literals (`10s`, `3050ms`, `10min`). Ranges are written as two arguments (`ScheduleEvent(EVENT_X, 10s, 15s)`), not as `randtime(...)`. `TaskScheduler` appears only in a few helper AIs; each subsection says where.
- Phase changes are driven by health checks in `DamageTaken` or `UpdateAI`, by mana (Deathwhisper), by timers (Lana'thel, Sindragosa air phases) or by `DoAction` calls from other scripts.
- Texts are emitted with `Talk(SAY_X)`; the numeric value is the `GroupID` in `creature_text`.

### 3.1 Lord Marrowgar (npc 36612)

**AC script:** `boss_lord_marrowgar.cpp` — AI class `boss_lord_marrowgar` (base `BossAI`, registered with `RegisterIcecrownCitadelCreatureAI`, `boss_lord_marrowgar.cpp:110,684`; npc id `icecrown_citadel.h:214`). Helper/add AIs and spell scripts in the same file that matter for timing: `npc_coldflame` (`NullCreatureAI`, flame line steps every 0.45 s for 12 s, `:344-345,369`), `npc_bone_spike` (`NullCreatureAI`, 8 s "Boned" achievement fail timer, `:452,486-488`), `spell_marrowgar_bone_spike_graveyard` (target count and `SAY_BONESPIKE`, `:559,575-584`), `spell_marrowgar_coldflame` / `spell_marrowgar_coldflame_bonestorm` (target/direction only), `spell_marrowgar_bone_slice` (spike immunity bookkeeping).
**Scheduling:** `EventMap` only (`events.ScheduleEvent` / `events.Repeat` / `events.RescheduleEvent`) with chrono literals (`10s`, `3050ms`, `10min`) and two-arg min,max ranges. All boss events are scheduled in `Reset()` (`:123-131`), not in `JustEngagedWith`; `events.Update(diff)` only runs after `UpdateVictim()` succeeds (`:181-184`), so the timers effectively count from pull. Events are not executed while the boss is casting (`:186-187`), which can push them late. No `TaskScheduler`, no raw diff timers. The two helper NPCs use their own local `EventMap` with numeric event ids 1/2.

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_BONE_SLICE` | 69055 | Melee replacement while `_boneSlice` is true (`:280-281`). No variants in script. |
| `SPELL_BONE_STORM` | 69076 | Non-triggered cast (`:217`); aura duration overridden to `RAID_MODE<uint32>(20000, 30000, 20000, 30000)` ms (`:226-228`). |
| `SPELL_BONE_SPIKE_GRAVEYARD` | 69057 | Cast normally outside Bone Storm; during Bone Storm cast only on heroic and then with the triggered flag set (`:198-200`). Difficulty IDs not listed in script. |
| `boneSpikeSummonId[3]` | 69062, 72669, 72670 | Cast by the impaled player on self (`:83,580`); count = 3 if `GetSpawnMode() & 1` (25-man) else 1 (`:559`). |
| `SPELL_IMPALED` | 69065 | Applied by the spike to the player (`:446`). |
| `SPELL_COLDFLAME_NORMAL` | 69140 | Outside Bone Storm (`:206`). |
| `SPELL_COLDFLAME_BONE_STORM` | 72705 | At each Bone Storm charge arrival (`:210,291`); spawns 4 lines (`:605`). |
| `SPELL_COLDFLAME_PASSIVE` / `SPELL_COLDFLAME_SUMMON` | 69145 / 69147 | Coldflame trigger NPC (`:56-57,361`). Damage spell IDs (DBM listens for 69146/70823/70824/70825) are not in script. |
| `SPELL_BERSERK` | 26662 | `icecrown_citadel.h:47`; cast at `:272`. |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| `EVENT_ENABLE_BONE_SLICE` | enables Bone Slice 69055 | 10 | re-armed 10 after each Bone Storm end | disabled at Bone Storm warn (`:213`) | `boss_lord_marrowgar.cpp:127`, `:267` |
| `EVENT_SPELL_BONE_SPIKE_GRAVEYARD` | 69057 | 10-15 | 15-20 | During Bone Storm: not cast on normal (event still repeats), cast triggered on heroic (`:199-200`) | `:128`, `:201` |
| `EVENT_SPELL_BONE_SPIKE_GRAVEYARD` (reschedule) | 69057 | 15-20 after Bone Storm end | — | normal only (`!IsHeroic()`) | `:269` |
| `EVENT_SPELL_COLDFLAME` | 69140 | 5 | 5 | not cast while Bone Storm aura is up (`:205`) | `:129`, `:207` |
| `EVENT_WARN_BONE_STORM` | `Talk` + cast 69076 | 45-50 | 90-95 (from cast start) | all difficulties | `:130`, `:221` |
| `EVENT_BEGIN_BONE_STORM` | set aura duration, start charging | 3.05 after warn | — | duration 20 (10N/10H) / 30 (25N/25H) (`:226`) | `:222` |
| `EVENT_BONE_STORM_MOVE` | charge to a far random player (2 candidates on 25-man, 1 on 10-man, `:242`) | 0 after begin | 5 (1 ms retry while still moving, `:237`) | Bone Storm only | `:229`, `:240` |
| `EVENT_SPELL_COLDFLAME_BONE_STORM` | 72705 | on each charge arrival | — | Bone Storm only | `:291` |
| `EVENT_END_BONE_STORM` | melee resumes | duration + 0.001 after begin (20.001 / 30.001) | — | — | `:230` |
| `EVENT_ENRAGE` | 26662 + `SAY_BERSERK` | 600 | — | all difficulties | `:131` |
| bone spike event `1` | fails "Boned" achievement | 8 after impale | — | — | `:452` |

**Phase logic**
- No `SetPhase` use; the fight is a single phase with a Bone Storm cycle.
- Bone Storm start (`EVENT_WARN_BONE_STORM`, `:212-223`): `_boneSlice = false`, `Talk(EMOTE_BONE_STORM)` (7) then `Talk(SAY_BONE_STORM)` (2) (`:214-215`), cast 69076, react passive, next warn `Repeat(90s, 95s)` (`:221`), begin scheduled `3050ms` (`:222`).
- Bone Storm end (`:261-270`): `events.CancelEvent(EVENT_BONE_STORM_MOVE)` (`:266`), `EVENT_ENABLE_BONE_SLICE` 10 s (`:267`), on normal `RescheduleEvent(EVENT_SPELL_BONE_SPIKE_GRAVEYARD, 15s, 20s)` (`:269`). Heroic keeps its running 15-20 cadence through the storm.
- Other texts: `SAY_ENTER_ZONE` (0) on first player within 100 yd (`:314-317`), `SAY_AGGRO` (1) (`:143`), `SAY_BONESPIKE` (3) when at least one spike hit (`:583-584`), `SAY_KILL` (4) (`:309`), `SAY_DEATH` (5) (`:296`), `SAY_BERSERK` (6) (`:273`).

### 3.2 Lady Deathwhisper (npc 36855)

**AC script:** `boss_lady_deathwhisper.cpp` — AI class `boss_lady_deathwhisperAI` (base `BossAI`, `boss_lady_deathwhisper.cpp:246-248`; npc id `icecrown_citadel.h:219`). Helper/add AIs and spell scripts in the same file that matter for timing: `npc_cult_fanaticAI` (`ScriptedAI`, `:675`), `npc_cult_adherentAI` (`ScriptedAI`, `:788`), `npc_vengeful_shadeAI` (`ScriptedAI`, `:912`, 2 s root then fixate), `npc_darnavanAI` (`ScriptedAI`, weekly-quest add, `:1004`), `spell_deathwhisper_mana_barrier_aura` (`:1125`), `at_lady_deathwhisper_entrance` (starts intro, `:1172-1186`).
**Scheduling:** `EventMap` (`events.ScheduleEvent` / `events.Repeat`) with chrono literals and two-arg min,max ranges; phase-tagged events use the `(time, group, phase)` overload, e.g. `ScheduleEvent(EVENT_SPELL_SHADOW_BOLT, 2s, 0, PHASE_ONE)` (`:288`). Boss events are scheduled in `JustEngagedWith` (`:282-290`) and in `DamageTaken` at the phase switch (`:320-328`). Add AIs use their own `EventMap`. The Vengeful Shade uses a raw `uint16 unroot_timer = 2000` diff timer (`:917,963-976`). Shade lifetime is `DespawnOrUnsummon(30s)` (`:485`); Darnavan uses `m_Events.AddEventAtOffset(..., 10s)` (`:525`). No `TaskScheduler`. Boss events are not executed while she is casting (`:340-341`).

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_MANA_BARRIER` | 70842 | Applied on engage (`:294`), removed at phase 2 (`:318`). |
| `SPELL_DEATH_AND_DECAY` | 71001 | Random target (`:370-371`). |
| `SPELL_DOMINATE_MIND_25` | 71289 | Target count `RAID_MODE<uint8>(0, 1, 1, 3)` (`:403`); event not scheduled on 10N (`:286`). Cast triggered per target (`:406`). |
| `SPELL_SHADOW_BOLT` | 71254 | Phase 1 filler (`:414`). |
| `SPELL_DARK_MARTYRDOM_T` / `SPELL_DARK_TRANSFORMATION_T` / `SPELL_DARK_EMPOWERMENT_T` | 70897 / 70895 / 70896 | Boss-side triggers for the cultist empower (`:641,644`). |
| `SPELL_FROSTBOLT` | 71420 | Phase 2, on victim (`:426`). |
| `SPELL_FROSTBOLT_VOLLEY` | 72905 | Phase 2 (`:430`). |
| `SPELL_TOUCH_OF_INSIGNIFICANCE` | 71204 | Phase 2, on victim (`:434`). |
| `SPELL_SUMMON_SHADE` | 71363 | Phase 2; count 1 (10N/10H), 2 (25N), 3 (25H) (`:443-447`); cast triggered per target (`:453`). |
| `SPELL_VENGEFUL_BLAST_PASSIVE` + blasts | 71494; 71544 (10N), 72010 (25N), 72011 (10H), 72012 (25H) | Shade (`:96-100,927,947-950`). |
| `SPELL_DARK_TRANSFORMATION` / `SPELL_DARK_EMPOWERMENT` | 70900 / 70901 | Non-triggered casts by the fanatic (`:699`) / adherent (`:813`). |
| `SPELL_DARK_MARTYRDOM_FANATIC` | 71236; 72495 (25N), 72496 (10H), 72497 (25H) | Script casts 71236 (`:709`); variants only in the `SpellHit` switch (`:711-714`). |
| `SPELL_DARK_MARTYRDOM_ADHERENT` | 70903; 72498 (25N), 72499 (10H), 72500 (25H) | Script casts 70903 (`:823`); variants at `:825-828`. |
| Fanatic: `SPELL_NECROTIC_STRIKE`, `SPELL_SHADOW_CLEAVE`, `SPELL_VAMPIRIC_MIGHT` | 70659, 70670, 70674 | `:736,740,744`. |
| Adherent: `SPELL_FROST_FEVER`, `SPELL_DEATHCHILL_BOLT`, `SPELL_DEATHCHILL_BLAST`, `SPELL_CURSE_OF_TORPOR`, `SPELL_SHORUD_OF_THE_OCCULT` | 67767, 70594, 70906, 71237, 70768 | Blast replaces Bolt for the Empowered Adherent (`:854-857`). |
| `SPELL_FANATIC_S_DETERMINATION` / `SPELL_ADHERENT_S_DETERMINATION` | 71235 / 71234 | On reanimation (`:755,877`). |
| `SPELL_BERSERK` | 26662 | `icecrown_citadel.h:47`; cast at `:366`. |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| `EVENT_BERSERK` | 26662 + `SAY_BERSERK` | 600 | — | all phases | `boss_lady_deathwhisper.cpp:284` |
| `EVENT_SPELL_DEATH_AND_DECAY` | 71001 | 10 | 22-30 | all phases | `:285`, `:372` |
| `EVENT_SPELL_DOMINATE_MIND_25` | 71289 + `SAY_DOMINATE_MIND` | 30 | 40-45 | all phases; not 10N (`:286`); targets 1 (25N, 10H) / 3 (25H) | `:287`, `:409` |
| `EVENT_SPELL_SHADOW_BOLT` | 71254 | 2 | 2.1 | phase 1 | `:288`, `:415` |
| `EVENT_SUMMON_WAVE_P1` | 3 adds (10-man) / 7 adds (25-man) (`:577-589`) | 5 | 60 normal / 45 heroic | phase 1 | `:289`, `:419` |
| `EVENT_EMPOWER_CULTIST` | random living cultist: 50% Dark Martyrdom, else Transformation (fanatic) / Empowerment (adherent) (`:640-646`) | 20-30 | 18-25 | phase 1 | `:290`, `:423` |
| `EVENT_SPELL_FROSTBOLT` | 71420 | 10-12 after phase 2 | 12 | phase 2 | `:320`, `:427` |
| `EVENT_SPELL_FROSTBOLT_VOLLEY` | 72905 | 19-21 after phase 2 | 13-15 | phase 2 | `:321`, `:431` |
| `EVENT_SPELL_TOUCH_OF_INSIGNIFICANCE` | 71204 | 6-9 after phase 2 | 6-9 | phase 2 | `:322`, `:435` |
| `EVENT_SPELL_SUMMON_SHADE` | 71363 x1/2/3 | 12-15 after phase 2 | 12 | phase 2 | `:323`, `:455` |
| `EVENT_SUMMON_WAVE_P2` | 3 adds (25H) / 1 random add (10H) (`:596-604`) | 45 after phase 2 | 45 | phase 2, heroic only (`:324`) | `:328`, `:439` |
| Fanatic: Necrotic Strike / Shadow Cleave / Vampiric Might | 70659 / 70670 / 70674 | 10-12 / 14-16 / 20-27 | 11-13 / 9.5-11 / 20-27 | per add, from spawn or reanimation (`Reset()` at `:768`) | `:685-687`, `:737,741,745` |
| Adherent: Frost Fever / Deathchill / Curse of Torpor / Shroud | 67767 / 70594 or 70906 / 71237 / 70768 | 10-12 / 14-16 / 14-16 / 32-39 | 9-13 / 9-13 / 9-13 / 27-32 | per add | `:798-801`, `:851,858,863,867` |
| `EVENT_CULTIST_DARK_MARTYRDOM_REVIVE` | reanimate + `SAY_ANIMATE_DEAD` | 6 after martyrdom lands (+5 ms) | — | per add | `:716,769` (fanatic), `:830,891` (adherent) |
| Vengeful Shade | unroot 2 s; despawn 30 s | — | — | — | `:917`, `:485` |
| Darnavan (weekly quest add): Bladestorm / Intimidating Shout / Mortal Strike / Sunder Armor | 65947 / 65930 / 65926 / 65936 | 10 / 20-25 / 25-30 / 5-8 | 90-100 / 90-120 / 15-30 / 3-7 | only when the Deprogramming weekly is active (`:576-579`) | `:1015-1018`, `:1091,1098,1102,1109` |

**Phase logic**
- `PHASE_INTRO` (1): `DoAction(ACTION_START_INTRO)` (0) from the area trigger (`:1182`) when not in combat: `Talk(SAY_INTRO_1)` (0) immediately (`:559`), then `SAY_INTRO_2`..`SAY_INTRO_7` (1..6) at 11, 21, 31.5, 39.5, 48.5, 58 s (`:561-566`).
- `PHASE_ONE` (2): `JustEngagedWith` does `events.Reset()`, `SetPhase(PHASE_ONE)` (`:282-283`), `Talk(SAY_AGGRO)` (7) (`:292`), casts Mana Barrier (`:294`). She does not chase while in phase 1 (`:266-267`).
- `PHASE_TWO` (3): triggered in `DamageTaken` when incoming damage >= remaining mana while in phase 1 (`:301`), not by HP. Threat reset (`:304-311`), `Talk(SAY_PHASE_2)` (8) and `Talk(EMOTE_PHASE_2)` (9) (`:313-314`), Mana Barrier removed (`:318`), `events.SetPhase(PHASE_TWO)` (`:319`), phase 2 events scheduled (`:320-323`); heroic adds taunt immunity and `EVENT_SUMMON_WAVE_P2` 45 s (`:324-329`).
- Nothing is explicitly cancelled: the phase-1-tagged events (Shadow Bolt, wave P1, Empower Cultist) are dropped by `EventMap` when they come due in another phase (`common/Utilities/EventMap.cpp:94`). Untagged Death and Decay, Dominate Mind and Berserk keep their running timers across the transition.
- Other texts: `SAY_DOMINATE_MIND` (10) (`:376`), `SAY_DARK_EMPOWERMENT` (11) / `SAY_DARK_TRANSFORMATION` (12) (`:645`, not emitted for the martyrdom branch), `SAY_ANIMATE_DEAD` (13) by the boss when a martyred add revives (`:757-758`, `:879-880`), `SAY_KILL` (14) (`:548`), `SAY_BERSERK` (15) (`:367`), `SAY_DEATH` (16) (`:502`).

### 3.3 Icecrown Gunship Battle (npc 36939 High Overlord Saurfang / 36948 Muradin Bronzebeard; ships 37215 Orgrim's Hammer / 37540 The Skybreaker)

**AC script:** `boss_icecrown_gunship_battle.cpp` — no single boss AI. Captains: `npc_high_overlord_saurfang_igbAI` (`ScriptedAI`, `boss_icecrown_gunship_battle.cpp:777`) and `npc_muradin_bronzebeard_igbAI` (`ScriptedAI`, `:1112`), mirror images of each other; ship health: `npc_gunshipAI` (`NullCreatureAI`, `:548`). Npc ids `icecrown_citadel.h:237-240`. Helper/add AIs and spell scripts in the same file that matter for timing: `PassengerController` (slot respawn cooldowns, `:408-493`, tables `:305-371`), `BattleExperienceEvent` (`BasicEvent`, add rank-ups, `:373-406`), `npc_gunship_boarding_leaderAI` (sergeants, `:1687`), `npc_gunship_boarding_add_realAI` (marines/reavers, `:1751`), `npc_gunship_mageAI` (Below Zero caster, `:1793`), `npc_gunship_gunnerAI` (riflemen/axethrowers, `:1858`), `npc_gunship_rocketeerAI` (mortars/rocketeers, `:1936`), `spell_igb_below_zero` (`:2542`), `spell_igb_cannon_blast` / `spell_igb_overheat_aura` (cannon heat, `:2299,2254`). Combat start comes from the instance script: transport event `EVENT_ENEMY_GUNSHIP_COMBAT` (22860) → `DoAction(ACTION_ENEMY_GUNSHIP_TALK)` on the friendly captain (`instance_icecrown_citadel.cpp:45,2230-2232`).
**Scheduling:** mixed.
- Captains: private `EventMap _events` with `ScheduleEvent` only (no `Repeat`; repeating events re-schedule themselves), chrono literals incl. sums (`24s + 600ms`) and min,max ranges; plus a raw `uint16 checkTimer = 1000` diff timer for threat upkeep (`:788,930-944`) and wall-clock `time_t` cooldowns (`_firstMageCooldown`, yell cooldowns, `:785-787`).
- Sergeants: `EventMap` (`:1696-1697`).
- Adds' rank-ups, boarding delays and wipe reset: `m_Events.AddEventAtOffset` (`BasicEvent`) (`:393,1549,1584,680`).
- Rocketeers and Burning Pitch: `GetSpellHistory()->AddCooldown` (`:1967,1501`).
- Slot respawns: `time_t` cooldown table polled by `EVENT_CHECK_RIFLEMAN` / `EVENT_CHECK_MORTAR` every 1.5 s.
- No `TaskScheduler`.

Faction mapping (script uses `DATA_TEAMID_IN_INSTANCE`): Horde raid = friendly Saurfang on Orgrim's Hammer, enemy Muradin + Skybreaker crew (Marine 36950, Sergeant 36961, Rifleman 36969, Mortar Soldier 36978, Sorcerer 37116). Alliance raid = friendly Muradin on The Skybreaker, enemy Saurfang + Kor'kron crew (Reaver 36957, Sergeant 36960, Axethrower 36968, Rocketeer 36982, Battle-Mage 37117) (`icecrown_citadel.h:244-253`). Timers below are identical for both sides; line pairs are given as Saurfang-AI / Muradin-AI.

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_BELOW_ZERO` | 69705 | Channelled by the enemy freeze mage on reaching its slot (`:1812-1818`); ejects cannon passengers and zeroes cannon energy (`:2558-2559`). Same ID both factions. |
| `SPELL_BATTLE_FURY` | 69637 | Cast by each captain on engage (`:809-810` / `:1145-1146`). Stack IDs DBM watches (69638, 72306) are not in script. |
| `SPELL_CLEAVE` | 15284 | Captains (`:1046` / `:1385`). |
| `SPELL_RENDING_THROW` | 70309 | Captain ranged attack when victim is out of melee (`:1062` / `:1401`). |
| `SPELL_TASTE_OF_BLOOD` | 69634 | Captain below 65% health (`:901-902` / `:1237-1238`). |
| `SPELL_BLADESTORM` / `SPELL_WOUNDING_STRIKE` | 69652 / 69651 | Boarding sergeants, both factions (`:1723,1727`). |
| `SPELL_DESPERATE_RESOLVE` | 69647 | Boarding adds below 25% health, once (`:1602-1605`). |
| `SPELL_EXPERIENCED` / `SPELL_VETERAN` / `SPELL_ELITE` / `SPELL_ADDS_BERSERK` | 71188 / 71193 / 71195 / 72525 | Rank-ups; the 72525 step is heroic only (`:390,405`). |
| `SPELL_SHOOT` / `SPELL_HURL_AXE` | 70162 (Skybreaker Rifleman) / 70161 (Kor'kron Axethrower) | Faction-specific (`:1912`). |
| `SPELL_ROCKET_ARTILLERY_A` / `SPELL_ROCKET_ARTILLERY_H` | 70609 (Skybreaker Mortar Soldier) / 69678 (Kor'kron Rocketeer) | Faction-specific (`:1962`). |
| `SPELL_BURNING_PITCH_A` / `SPELL_BURNING_PITCH_H` | 70403 (cast by Skybreaker adds, Horde raid) / 70397 (cast by Kor'kron adds, Alliance raid) | Cast by adds with no valid target, 3-4 s cooldown (`:1497-1501`). |
| `SPELL_OVERHEAT` | 69487 | Player cannon at 100 energy, with `SAY_OVERHEAT` (0) to the gunner (`:2332-2337`). |
| `SPELL_TELEPORT_PLAYERS_ON_VICTORY` | 72340 | Cast by the friendly ship on victory (`:655-657`). |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| Intro (Horde): `EVENT_INTRO_H_1`, `_H_2`, summon Skybreaker, `_H_3`, `_H_4` | `SAY_SAURFANG_INTRO_1..4`, enemy ship spawn | 5, 16, 24.6, 29.6, 39.2 after gossip | — | Horde raid | `boss_icecrown_gunship_battle.cpp:798-802` |
| Intro (Alliance): `EVENT_INTRO_A_1`, `_A_2`, summon Orgrim's Hammer, `_A_3`, `_A_4`, `_A_5` | `SAY_MURADIN_INTRO_1..5`, enemy ship spawn | 5, 10, 28, 33, 39, 45 after gossip | — | Alliance raid | `:1133-1138` |
| Combat start (`ACTION_ENEMY_GUNSHIP_TALK`) | boss state `IN_PROGRESS`, engage frames | not in script (transport event 22860) | — | — | `instance_icecrown_citadel.cpp:2230-2232`; handled `:827-846` / `:1163-1182` |
| `EVENT_ADDS` | enemy captain yell + boarding party: 2 marines + 1 sergeant (10-man) / 4 + 2 (25-man), portal 21 s | 12 after combat start | 60 | — | `:858` / `:1194`; repeat `:1016` / `:1355` |
| Boarding stagger | each boarder starts moving 3 s x (slot - `SLOT_MARINE_1`) after spawn (0-9 s marines, 12/15 s sergeants) | — | — | — | `:1584` |
| `EVENT_ADDS_BOARD_YELL` | friendly captain `SAY_*_BOARD` | 6 after each `EVENT_ADDS` | — | — | `:1015` / `:1354` |
| `EVENT_SUMMON_MAGE` (first) | enemy captain yell + freeze mage spawn; Below Zero 69705 when the mage reaches its slot | when the enemy ship first drops below 90% health (`:576-581`), but not earlier than 45 s after the enemy captain's AI was created (`:785` / `:1120`, `:850-854` / `:1186-1190`) | — | HP-gated, once (`_summonedFirstMage`) | `:852,854` / `:1188,1190` |
| `EVENT_SUMMON_MAGE` (later) | same | — | 30-33.5 after the freeze mage dies | — | `:895` / `:1231` |
| `EVENT_CHECK_RIFLEMAN` | respawn riflemen/axethrowers (4 on 10-man, 8 on 25-man), captain yell max once per 5 s | 13 after combat start | poll 1.5; a slot refills 30 s after its occupant died (slot `Cooldown` 30, `:312-320,346-354`) | — | `:859,1031` / `:1195,1370` |
| `EVENT_CHECK_MORTAR` | respawn mortars/rocketeers (2 / 4) | 13 after combat start | poll 1.5; 30 s slot cooldown (`:322-326,356-360`) | — | `:860,1042` / `:1196,1381` |
| Rocket Artillery | 70609 / 69678 | on reaching slot | 9 per rocketeer | — | `:1967` |
| `EVENT_CLEAVE` | 15284 | 3-6 after captain engages | 4-8 | — | `:812,1047` / `:1148,1386` |
| `EVENT_BLADESTORM` | 69652 | 13-18 after sergeant engages | 25-30 | — | `:1696`, `:1724` |
| `EVENT_WOUNDING_STRIKE` | 69651 | 5-10 after sergeant engages | 7-13 | — | `:1697`, `:1728` |
| `BattleExperienceEvent` | 71188 → 71193 → 71195 → 72525 | 100 after the add reaches its slot / boards | +70, +60, then +90 (heroic only) | per add; last step `IsHeroic()` (`:390`) | `:406`, `:393`, `:1549,1613` |
| Burning Pitch | 70403 / 70397 | when an add has no valid target | 3-4 | — | `:1501` |
| `EVENT_KEEP_PLAYER_IN_COMBAT` | keeps all players in combat with the friendly captain | 0.001 after combat start | 4 | while `IN_PROGRESS` | `:838,985` / `:1174,1324` |
| Wipe reset | teleport + unload transports | 8 after defeat | — | — | `:680` |
| Berserk / enrage | none in script | — | — | — | — |

**Phase logic**
- No `SetPhase` / phases. Sequence: gossip on the friendly captain (`sGossipSelect`, `:791-803` / `:1126-1139`) → intro texts → enemy ship spawned → transport event 22860 → `ACTION_ENEMY_GUNSHIP_TALK` (-369390, `icecrown_citadel.h:562`) on the friendly captain: `SetBossState(IN_PROGRESS)`, `DoAction(ACTION_SPAWN_ALL_ADDS)` (2) on the enemy captain, `Talk(SAY_SAURFANG_INTRO_5)` (4) / `Talk(SAY_MURADIN_INTRO_6)` (5), then enemy reply `SAY_MURADIN_INTRO_H` (7) at +4 s / `SAY_SAURFANG_INTRO_A` (6) at +5 s, and `SAY_SAURFANG_INTRO_6` (5) / `SAY_MURADIN_INTRO_7` (6) at +11 s (`:835-837,969-975` / `:1171-1173,1308-1314`). Engage frames: enemy ship index 1, own ship index 2 (`:840-845` / `:1176-1181`).
- First freeze mage: `npc_gunshipAI::DamageTaken` on the enemy ship at `HealthBelowPctDamaged(90, damage)` → `DoAction(ACTION_SPAWN_MAGE)` (1) on the enemy captain (`:570-581`).
- Text ids at each recurring step: adds wave `SAY_SAURFANG_ENTER_SKYBREAKER` (8) (`:994`) / `SAY_MURADIN_ENTER_ORGRIMMS_HAMMER` (9) (`:1333`); boarding reply `SAY_MURADIN_BOARD` (8) (`:1020`) / `SAY_SAURFANG_BOARD` (7) (`:1359`); mage `SAY_SAURFANG_MAGES` (11) (`:990`) / `SAY_MURADIN_SORCERERS` (12) (`:1329`); ranged respawn `SAY_SAURFANG_AXETHROWERS` (9) (`:1027`) / `SAY_MURADIN_RIFLEMAN` (10) (`:1366`); artillery respawn `SAY_SAURFANG_ROCKETEERS` (10) (`:1038`) / `SAY_MURADIN_MORTAR` (11) (`:1377`).
- End: a ship reaching lethal damage calls `JustDied` (`:563-567,584-682`). Victory if the dying ship is the enemy transport (`:590`): friendly captain `Talk(SAY_MURADIN_VICTORY)` (13) or `Talk(SAY_SAURFANG_VICTORY)` (12) (`:637-645`), then the friendly ship casts 72340 (`:655-657`). Defeat: `SAY_MURADIN_WIPE` (14) / `SAY_SAURFANG_WIPE` (13), reset after 8 s (`:680`), gunship respawn 30 s later (`instance_icecrown_citadel.cpp:1211`).
- Extra wipe rule: with config `WipeGunshipBlizzlike.Enable` (default 1), the friendly ship is killed as soon as no living player is outside a vehicle (`:686-705`).

### 3.4 Deathbringer Saurfang (npc 37813)

**AC script:** `boss_deathbringer_saurfang.cpp` — AI class `boss_deathbringer_saurfangAI` (base `BossAI`, `boss_deathbringer_saurfang.cpp:337`). Helper/add AIs and spell scripts in the same file that matter for timing:
- `npc_high_overlord_saurfang_iccAI` (Horde intro/outro, starts at `:618`) and `npc_muradin_bronzebeard_iccAI` (Alliance intro/outro) — drive the pre-combat RP that DBM's `timerCombatStart` tracks; they call `ACTION_INTRO_DONE` on the boss (`:847`, `:1163`).
- `npc_icc_blood_beastAI` (`ScriptedAI`, `:1926`) — rooted 1.5 s after spawn (`:1931`), casts Scent of Blood on itself on `ACTION_GAIN_SCENT_OF_BLOOD` (`:1938-1939`).
- `spell_deathbringer_blood_link_aura` (`:1705`) — periodic tick fires `ACTION_MARK_OF_THE_FALLEN_CHAMPION` when energy == max energy (`:1717-1719`); this is the only trigger for Mark, there is no timer.
- `spell_deathbringer_blood_nova_targeting` (`:1817`) — one random target, prefers targets >= 12 yd (`:1837`), min pool 10 on 25-man / 4 on 10-man (`:1832`).
- `spell_deathbringer_boiling_blood` (`:1874`) — never the tank (`:1885`); 1 target for 72385/72442 (10N/10H), otherwise 3 (`:1889-1896`).

**Scheduling:** `EventMap` only (`events.ScheduleEvent`) with chrono literals; first casts are one-arg fixed values (`15s + 500ms`, `17s`, `20s`, `30s`), repeats use the two-arg min,max overload (`20s, 25s`) which resolves through `randtime` (`common/Utilities/EventMap.cpp:59-62`). No `TaskScheduler`, no `Repeat`. Raw `uint` diff timers only for non-ability checks: `_transportCheckTimer` 1000 ms (`:354`, `:495-508`) and blood beast `timer1` 1500 ms (`:1931`, `:1944-1953`). Events are executed one per `UpdateAI` tick and only while the boss is not casting (`:510-513`), and every repeat is scheduled from the moment the event executes, so slip accumulates.

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_BLOOD_NOVA_TRIGGER` | 72378 | What the boss actually casts, non-triggered (`:534`). `SPELL_BLOOD_NOVA` = 72380 is the damage spell; blood-link script lists damage ids 72380, 72438, 72439, 72440 (`:1741-1744`). |
| `SPELL_RUNE_OF_BLOOD` | 72410 | `DoCastVictim` (`:539`). `SPELL_RUNE_OF_BLOOD_S` 72408 is a passive self-aura applied in `Reset` (`:360`). |
| `SPELL_BOILING_BLOOD` | 72385 | Cast non-triggered (`:543`). Script names 72385 / 72442 as 10N / 10H (`:1889`); 25-man ids not in script. |
| `SPELL_SUMMON_BLOOD_BEAST` | 72172 | Loop casts 72172 and 72173 (`:518-519`). |
| `SPELL_SUMMON_BLOOD_BEAST_25_MAN` | 72356 | 25-man only, additional: 72356, 72357, 72358 (`:520-522`). So 2 beasts on 10, 5 on 25. |
| `SPELL_SCENT_OF_BLOOD` | 72769 | Heroic only; each living Blood Beast casts it on itself, non-triggered (`:1939`). |
| `SPELL_MARK_OF_THE_FALLEN_CHAMPION` | 72293 | Cast non-triggered on a random player without the mark, resets energy to 0 (`:563-567`). `RAID_MODE<uint32>(3, 5, 3, 5)` at `:584` is the achievement threshold only. |
| `SPELL_FRENZY` | 72737 | Triggered self-cast at `HealthBelowPct(31)` (`:443-446`). |
| `SPELL_BERSERK` | 26662 | `icecrown_citadel.h:47`; cast at `:547`. |
| `SPELL_BLOOD_POWER` / `SPELL_BLOOD_LINK` | 72371 / 72178 | Passive; energy bar mechanic. |
| `SPELL_RESISTANT_SKIN` / `SPELL_BLOOD_LINK_BEAST` | 72723 / 72176 | Applied to each beast on summon (`:459-460`). |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| `EVENT_BOILING_BLOOD` | 72385 | 15.5 | 15-20 | all | `boss_deathbringer_saurfang.cpp:393` / `:544` |
| `EVENT_BLOOD_NOVA` | 72378 | 17 | 20-25 | all | `:394` / `:535` |
| `EVENT_RUNE_OF_BLOOD` | 72410 on victim | 20 | 20-25 | all | `:395` / `:540` |
| `EVENT_SUMMON_BLOOD_BEAST` | 72172+72173 (+72356..72358 on 25) + `Talk(SAY_BLOOD_BEASTS)` | 30 | 40 | all | `:391` / `:524` |
| `EVENT_BLOOD_BEAST_SCENT_OF_BLOOD` | `Talk(EMOTE_SCENT_OF_BLOOD)` + beasts cast 72769 | 10 after each summon | (re-armed by each summon) | `IsHeroic()` | `:526` |
| `EVENT_BERSERK` | 26662 + `Talk(SAY_BERSERK)` | 480 normal / 360 heroic | none | `IsHeroic() ? 6min : 8min` | `:392` |
| Frenzy (not an event) | 72737 | HP < 31% | once (`_frenzied`) | checked in `DamageTaken` | `:443-447` |
| Mark of the Fallen Champion (not an event) | 72293 | energy == max | each time energy refills | driven by Blood Link periodic tick; tick period not in script (DBC) | `:1717-1719`, `:562-571` |
| Intro Alliance -> attackable | `ACTION_INTRO_DONE` | 24.5 + walk + 15.6 after Muradin's `SAY_INTRO_ALLIANCE_1` | - | walk time to `firstStepPos` not in script (spawn pos and walk speed are DB) | `:1014`, `:1140`, `:1094`, `:1160-1166` |
| Intro Horde -> attackable | `ACTION_INTRO_DONE` | 21.4 + walk + 66.2 after `SAY_INTRO_HORDE_1` | - | same caveat | `:668`, `:795`, `:746`, `:844-850` |

**Phase logic**
- No combat phases. `Phases` enum (`PHASE_INTRO_A` = 1, `PHASE_INTRO_H` = 2, `PHASE_COMBAT` = 3, `:213-220`) is only used by the intro NPCs' own `_events` (`:666`, `:1011`); the boss never calls `SetPhase`.
- Combat start: `JustEngagedWith` (`:366`) does nothing until `_introDone`; then `events.Reset()` (`:390`) and schedules the five events above (`:391-395`); `Talk(SAY_AGGRO)` = 7 (`:388`).
- 30% soft transition: `!_frenzied && HealthBelowPct(31)` in `DamageTaken` -> `DoCast(me, SPELL_FRENZY, true)` + `Talk(SAY_FRENZY)` = 11 (`:443-447`). No event is cancelled or rescheduled.
- Berserk: `Talk(SAY_BERSERK)` = 12 (`:548`). Nothing cancelled.
- Other texts: `SAY_MARK_OF_THE_FALLEN_CHAMPION` = 8 on `SpellHitTarget` of 72293 (`:482-483`); `SAY_BLOOD_BEASTS` = 9 (`:523`); `EMOTE_SCENT_OF_BLOOD` = 14 (`:529`); `SAY_KILL` = 10 (`:438`); `SAY_DEATH` = 13 (`:407`).
- Intro texts relevant to DBM's pull timer: Alliance — Muradin `SAY_INTRO_ALLIANCE_1` = 0 at t0 (`:1009`), boss `SAY_INTRO_ALLIANCE_2` = 0 at t0+1 (`:1012`, `:1127`), boss `SAY_INTRO_ALLIANCE_3` = 1 at t0+18.4 (`:1013`, `:1132`). Horde — High Overlord `SAY_INTRO_HORDE_1` = 0 at t0 (`:665`), boss `SAY_INTRO_HORDE_2` = 4 at t0+5 (`:667`, `:787`).
- DoAction ids on the boss: `ACTION_MARK_OF_THE_FALLEN_CHAMPION` = -72293 (`:562`), `ACTION_INTRO_DONE` = -3781305 (`:572`). To beasts: `ACTION_GAIN_SCENT_OF_BLOOD` = -3781307 (`:530`).

### 3.5 Festergut (npc 36626)

**AC script:** `boss_festergut.cpp` — AI class `boss_festergutAI` (base `BossAI`, `boss_festergut.cpp:89`). Helper/add AIs and spell scripts in the same file that matter for timing:
- `spell_festergut_pungent_blight` (`:276`) — on hit removes Inoculated from players (`:306`), emits `EMOTE_PUNGENT_BLIGHT` and tells Putricide `ACTION_FESTERGUT_GAS` (`:296-300`).
- `spell_festergut_gastric_bloat` (`:350`) — at 10 stacks removes the aura and casts Gastric Explosion 72227 (`:362-366`).
- `spell_festergut_blighted_spores_aura` (`:316`) — grants Inoculated when the spore DoT ends; at most one stack per 10 s (`:335`).
- `npc_stinky_iccAI` (`ScriptedAI`, `:422`) — trash dog, own `EventMap`.
- Professor Putricide (`boss_professor_putricide.cpp`): `ACTION_FESTERGUT_COMBAT` moves him to the balcony (`:472-473`); on arrival he yells `SAY_FESTERGUT_GASEOUS_BLIGHT` and Festergut gets Gaseous Blight 69157 (`:430-433`); `ACTION_FESTERGUT_GAS` = yell + visual 69125 (`:478-480`); `ACTION_FESTERGUT_DEATH` = `sayFestergutDeathTimer = 4000` (`:476`). The heroic Malleable Goo is **not** scheduled in Putricide's file; it is Festergut's own event (`boss_festergut.cpp:129`, `:242-247`) that makes Putricide cast 72296. `SPELL_MALLEABLE_GOO_BALCONY` = 72296 is only declared in `boss_professor_putricide.cpp:65`.

**Scheduling:** `EventMap` only, chrono literals; mix of one-arg fixed (`5min`, `34s`) and two-arg min,max (`25s, 30s`). `events.RescheduleEvent` once (`:204`), `events.DelayEventsToMax(20s, 1)` once (`:222`; pushes any group-1 event due in < 20 s to exactly 20 s, `common/Utilities/EventMap.cpp:144-158`). Vile Gas is the only event in group 1 (`:126`, `:235`). No `TaskScheduler`, no `Repeat`. Raw `uint32` diff timer only in Putricide for the death yell (4000 ms, `boss_professor_putricide.cpp:476`). Events execute only while not casting (`:187-190`).

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_INHALE_BLIGHT` | 69165 | Non-triggered self-cast (`:208`). Buff ids (Inhaled Blight) not in script. |
| `SPELL_PUNGENT_BLIGHT` | 69195 | Non-triggered (`:202`), replaces the 4th inhale. |
| `SPELL_GASTRIC_BLOAT` | 72219 | On victim, non-triggered (`:239`). Comment: 72214 would be the proc version (`:50`). |
| `SPELL_GASTRIC_EXPLOSION` | 72227 | At 10 stacks (`:362-366`). |
| `SPELL_GAS_SPORE` | 69278 | `CastCustomSpell(..., SPELLVALUE_MAX_TARGETS, RAID_MODE<int32>(2, 3, 2, 3), me)` (`:220`). |
| `SPELL_VILE_GAS` | 69240 | Cast by Festergut himself, non-triggered, all difficulties (`:234`). Prefers targets >= 5 yd away if at least `RAID_MODE<uint32>(3, 8, 3, 8)` exist (`:227-233`). |
| `SPELL_MALLABLE_GOO_H` | 72296 | Heroic only; cast by Putricide, triggered, on a random non-tank (`:243-245`). |
| `SPELL_INOCULATED` | 69291 | Achievement requires max stack < 3 (`:411`). |
| `gaseousBlight[3]` | 69157, 69162, 69164 | Room aura, large / medium / small (`:63`); stepped down on inhale 1 and 2 (`:211-212`), removed on every inhale event (`:197`). |
| `SPELL_BERSERK2` | 47008 | `icecrown_citadel.h:48`; triggered at `:193`. |
| Stinky: `SPELL_DECIMATE` / `SPELL_MORTAL_WOUND` / `SPELL_PLAGUE_STENCH` | 71123 / 71127 / 71805 | Trash, `:58-60`. |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| `EVENT_BERSERK` | 47008 + `Talk(SAY_BERSERK)` | 300 | none | all | `boss_festergut.cpp:123` |
| `EVENT_INHALE_BLIGHT` | 69165 (casts 1-3) or 69195 Pungent Blight (4th) | 25-30 | 34 | `_inhaleCounter == 3` -> Pungent, counter reset | `:124` / `:215` |
| `EVENT_GAS_SPORE` | 69278 | 20-25 | 40-45 | all | `:125` / `:221` |
| `EVENT_GAS_SPORE` (reschedule) | - | - | 20-25 after each Pungent Blight | at Pungent Blight cast start | `:204` |
| `EVENT_VILE_GAS` | 69240 | 30-40 | 28-35 | all difficulties; never sooner than 20 after a Gas Spore | `:126` / `:235`, delay `:222` |
| `EVENT_GASTRIC_BLOAT` | 72219 | 12.5-15 | 15-17.5 | all | `:127` / `:240` |
| `EVENT_FESTERGUT_GOO` | Putricide casts 72296 | 15-20 | 15-20 | `IsHeroic()` | `:129` / `:247` |
| Stinky `EVENT_DECIMATE` | 71123 | 20-25 | 20-25 | trash | `:435` / `:455` |
| Stinky `EVENT_MORTAL_WOUND` | 71127 | 1.5-2.5 | 1.5-2.5 | trash | `:436` / `:459` |

Derived cycle (from `:198-215`): Inhale 1 at T = 25-30, Inhale 2 at T+34, Inhale 3 at T+68, Pungent Blight at T+102, next Inhale 1 at T+136. All values are event-to-event (cast start).

**Phase logic**
- No phases and no HP triggers; the only state is `_inhaleCounter` (0-3, `:98`, `:198-212`).
- Pull: `Talk(SAY_AGGRO)` = 1 (`:132`); Putricide `DoAction(ACTION_FESTERGUT_COMBAT)` = -366260 (`:138`, `icecrown_citadel.h:566`). When Putricide reaches the balcony: Putricide `Talk(SAY_FESTERGUT_GASEOUS_BLIGHT)` = 0 and boss state set `IN_PROGRESS` (`boss_professor_putricide.cpp:430-433`, `:479`). Arrival time not in script (`MoveCharge` speed 15.0, `:473`).
- Gas Spore: `Talk(EMOTE_WARN_GAS_SPORE)` = 3 then `Talk(EMOTE_GAS_SPORE)` = 2 (`:218-219`); delays Vile Gas via `DelayEventsToMax(20s, 1)` (`:222`).
- Pungent Blight (4th inhale event): `Talk(EMOTE_WARN_PUNGENT_BLIGHT)` = 5, `Talk(SAY_PUNGENT_BLIGHT)` = 4 (`:200-201`), `events.RescheduleEvent(EVENT_GAS_SPORE, 20s, 25s)` (`:204`); on hit `Talk(EMOTE_PUNGENT_BLIGHT)` = 6 and Putricide `DoAction(ACTION_FESTERGUT_GAS)` = -366261 -> Putricide `SAY_FESTERGUT_GASEOUS_BLIGHT` = 0 (`:296-300`, `boss_professor_putricide.cpp:478-480`).
- Berserk: `Talk(SAY_BERSERK)` = 8 (`:194`). Death: `Talk(SAY_DEATH)` = 9, Putricide `ACTION_FESTERGUT_DEATH` = -366262 -> `SAY_FESTERGUT_DEATH` = 1 after 4 s (`:144-146`, `boss_professor_putricide.cpp:476`, `:500`). Kill: `SAY_KILL` = 7 (`:167`). Stinky dies: `SAY_STINKY_DEAD` = 0 (`:474`).

### 3.6 Rotface (npc 36627)

**AC script:** `boss_rotface.cpp` — AI class `boss_rotfaceAI` (base `BossAI`, `boss_rotface.cpp:126`). Helper/add AIs and spell scripts in the same file that matter for timing:
- `npc_little_oozeAI` (`ScriptedAI`, `:345`) and `npc_big_oozeAI` (`ScriptedAI`, `:430`) — both cast Sticky Ooze on their own `EventMap` (`:388`, `:407`, `:474`, `:490`). The big ooze cancels it when it starts exploding (`:457-460`, called from `:662`, `:719`).
- `spell_rotface_mutated_infection` / `_aura` (`:511`, `:562`) — one random non-tank without the debuff (`:525-533`), whispers `EMOTE_MUTATED_INFECTION` to the target (`:547`); on removal the target casts the summon-ooze spell (`:568`).
- `spell_rotface_large_ooze_combine` (`:607`) and `spell_rotface_large_ooze_buff_combine` (`:679`) — Unstable Ooze stacks; at 5 stacks the big ooze casts Unstable Ooze Explosion 69839, non-triggered (`:648-663`, `:705-720`).
- `npc_precious_iccAI` (`ScriptedAI`, `:817`) — trash dog.
- Professor Putricide: `ACTION_ROTFACE_COMBAT` moves him to the balcony (`boss_professor_putricide.cpp:482-483`), `ACTION_ROTFACE_DEATH` = `sayRotfaceDeathTimer = 4500` (`:486`). Both of his assists are scheduled in **`boss_rotface.cpp`**: the Ooze Flood yell (`:301-309`) and the heroic Vile Gas (`:166-167`, `:311-325`).

**Scheduling:** `EventMap` only, chrono literals; one-arg fixed for everything except heroic Vile Gas, which uses two-arg min,max (`15s, 20s`). Mutated Infection repeats with the `Milliseconds infectionCooldown` member (`:132`, `:138`, `:299`). `events.DelayEvents(1ms)` after each Slime Spray (`:286`, shifts all pending events by 1 ms). No `TaskScheduler`, no `Repeat`. Oozes and Precious have their own `EventMap`. Raw `uint32` diff timer only in Putricide for the death yell (4500 ms). Boss events execute only while not casting (`:267-270`).

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_SLIME_SPRAY` | 69508 | `DoCastSelf`, non-triggered, facing a stalker summoned on a random non-tank (`:277-283`). Damage ids listed: 69507, 71213, 73189, 73190 (`:239-242`). |
| `SPELL_MUTATED_INFECTION` | 69674 | `CastCustomSpell(..., SPELLVALUE_MAX_TARGETS, 1, nullptr, false)` (`:298`). Difficulty id via `GetSpellIdForDifficulty` (`:196`). |
| `SPELL_VILE_GAS_H` | 69240 | Heroic only, cast by Putricide, triggered (`:322`). Prefers targets >= 5 yd away if at least `RAID_MODE<uint32>(3, 8, 3, 8)` exist (`:314-320`). |
| `oozeFloodSpells[4]` | 69782, 69796, 69798, 69801 | One per quadrant, rotating from a random start (`:94`, `:179`, `:305-307`). `SPELL_OOZE_FLOOD_PERIODIC` = 69788. |
| `SPELL_STICKY_OOZE` | 69774 | Little and big oozes, on victim, non-triggered (`:406`, `:489`). |
| `SPELL_RADIATING_OOZE` / `SPELL_WEAK_RADIATING_OOZE` | 69760 / 69750 | Big / little ooze self-aura at spawn (`:470`, `:386`). |
| `SPELL_UNSTABLE_OOZE` | 69558 | Big ooze self-aura at spawn (`:471`), stacks set with `SetStackAmount` (`:635`, `:698`). |
| `SPELL_UNSTABLE_OOZE_EXPLOSION` | 69839 | At 5 stacks (`:663`, `:720`). Trigger 69832 (`:67`). |
| Precious: `SPELL_DECIMATE` / `SPELL_MORTAL_WOUND` / `SPELL_AWAKEN_PLAGUED_ZOMBIES` | 71123 / 71127 / 71159 | Trash; zombies are cast 11 times per event (`:880-881`). |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| `EVENT_SLIME_SPRAY` | 69508 | 20 | 20 | all | `boss_rotface.cpp:160` / `:287` |
| `EVENT_MUTATED_INFECTION` | 69674 | 14 | `infectionCooldown` = 14 | 10-man: constant 14 | `:164` / `:299`, init `:138` |
| `EVENT_HASTEN_INFECTIONS` | `infectionCooldown -= 2s` while it is >= 8 s | 90 | 90 | `Is25ManRaid()` only | `:162-163` / `:291-294` |
| `EVENT_ROTFACE_OOZE_FLOOD` | Putricide `Talk(SAY_ROTFACE_OOZE_FLOOD)` + flood spell | 8 | 25 | all | `:165` / `:309` |
| `EVENT_ROTFACE_VILE_GAS` | Putricide casts 69240 | 15-20 | 15-20 | `IsHeroic()` | `:167` / `:324` |
| Ooze `EVENT_STICKY_OOZE` | 69774 | 5 after spawn | 15 | little and big oozes | `:388` / `:407`, `:474` / `:490` |
| Unstable Ooze Explosion (not an event) | 69839 | 5 stacks of 69558 | - | - | `:648-663`, `:705-720` |
| Precious `EVENT_DECIMATE` | 71123 | 20-25 | 20-25 | trash | `:830` / `:872` |
| Precious `EVENT_SUMMON_ZOMBIES` | 71159 x11 | 25-30 | 20-25 | trash | `:832` / `:882` |
| Precious `EVENT_MORTAL_WOUND` | 71127 | 1.5-2.5 | 1.5-2.5 | trash | `:831` / `:876` |
| Berserk | none | - | - | no berserk event exists; `SAY_BERSERK` = 7 is declared (`:35`) but never used | - |

Derived 25-man Mutated Infection interval (from `:291-294`): 14 s until 90 s, 12 s until 180 s, 10 s until 270 s, 8 s until 360 s, then 6 s for the rest of the fight (at 450 s the check fails and the hasten event stops).

**Phase logic**
- No phases, no HP triggers.
- Pull: `events.Reset()` (`:159`), `Talk(SAY_AGGRO)` = 1 (`:170`), Putricide `DoAction(ACTION_ROTFACE_COMBAT)` = -366270 (`:174`, `icecrown_citadel.h:571`); Ooze Flood start quadrant randomised (`:179`).
- Slime Spray: `Talk(EMOTE_SLIME_SPRAY)` = 2 before the cast (`:282`), `Talk(SAY_SLIME_SPRAY)` = 3 on `SpellHitTarget` of 69508 (`:236-237`). Skipped silently when no non-tank target exists, but still rescheduled (`:277-287`).
- Ooze Flood: Putricide `Talk(SAY_ROTFACE_OOZE_FLOOD)` = 2 (`:304`; enum `:39` and `boss_professor_putricide.cpp:37`).
- Mutated Infection: `Talk(EMOTE_MUTATED_INFECTION, target)` = 9 (`:547`).
- Ooze explosion: big ooze `Talk(EMOTE_UNSTABLE_EXPLOSION)` = 4 and Rotface `Talk(SAY_UNSTABLE_EXPLOSION)` = 5 (`:657-658`, `:714-715`); the ooze gets `DoAction(EVENT_STICKY_OOZE)` which cancels its Sticky Ooze (`:662`, `:460`).
- Death: `Talk(SAY_DEATH)` = 8 (`:198`), Putricide `ACTION_ROTFACE_DEATH` = -366272 -> `SAY_ROTFACE_DEATH` = 3 after 4.5 s (`:200`, `boss_professor_putricide.cpp:486`, `:511`). Kill: `SAY_KILL` = 6 (`:220`). Precious dies: `SAY_PRECIOUS_DIES` = 0 (`:853`).

### 3.7 Professor Putricide (npc 36678)

**AC script:** `boss_professor_putricide.cpp` — AI class `boss_professor_putricideAI` (base `BossAI`, `DATA_PROFESSOR_PUTRICIDE`). Helper/add AIs and spell scripts in the same file that matter for timing: `npc_putricide_oozeAI` (base `ScriptedAI`; shared by `npc_volatile_ooze` and `npc_gas_cloud`, 1 s retarget delay before each Adhesive / Gaseous Bloat cast), `spell_putricide_unstable_experiment` (alternates ooze / gas cloud via `DATA_EXPERIMENT_STAGE`, `boss_professor_putricide.cpp:999-1000`), `spell_putricide_gaseous_bloat_aura` (one stack removed per tick, `:1060`), `spell_putricide_unbound_plague` (plague transfer by `AddAura`, no new cast, `:1264`), `spell_putricide_choking_gas_bomb` (2 of 3 bombs, `:1311-1319`), `npc_putricide_mutated_abomination` (`VehicleAI`, no timers).
**Scheduling:** Boss uses `EventMap` only (`events.ScheduleEvent` with chrono literals, two-arg min,max ranges, and `randtime(...) + heroicDelay` at `:725-726`); every repeat is a fresh `ScheduleEvent` inside the handler (no `Repeat`). Combat abilities are in group `EVENT_GROUP_ABILITIES` (`:140`) so that `events.DelayEvents(24s + heroicDelay, EVENT_GROUP_ABILITIES)` (`:681`) pushes all of them at each phase change. No `TaskScheduler`. Raw `uint16`/`uint32` diff timers: `sayFestergutDeathTimer` 4000 / `sayRotfaceDeathTimer` 4500 (`:476`, `:486`, outside this encounter) and `_newTargetSelectTimer` 1000 in the ooze AI (`:781`, `:818-824`). Events are only executed when the boss is not casting (`:529`), one event per update (`:539`).

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_SLIME_PUDDLE_TRIGGER` | 70341 | Triggered cast on 2 random targets (`:548-551`). No `RAID_MODE` anywhere in this file; difficulty variants resolved by spell-difficulty DBC (not in script). |
| `SPELL_UNSTABLE_EXPERIMENT` | 70351 | Normal cast in P1/P2 (`:557`); cast twice **triggered** at each heroic transition (`:691-692`). |
| `SPELL_MALLEABLE_GOO` | 70852 | Triggered (`:640`, `:648`). Targets: 10-man 1, 25N 2, 25H 3 (`:631-650`). `SPELL_MALLEABLE_GOO_BALCONY` 72296 is defined (`:65`) but never used in this file. |
| `SPELL_CHOKING_GAS_BOMB` | 71255 | Normal cast (`:655`); bomb NPC casts 71259 periodic + 71280 explosion trigger (`:383-384`). |
| `SPELL_TEAR_GAS` | 71617 | Normal mode transition only (`:683-685`). Related: 71618 creature stun, 71620 cancel (`:614`), 73170 periodic trigger (`:561`). |
| `SPELL_CREATE_CONCOCTION` | 71621 | Transition 1→2 at the table (`:570`). Cast time via `GetSpellForDifficultyFromSpell(...)->CalcCastTime()` (`:571`), value not in script. |
| `SPELL_GUZZLE_POTIONS` | 71893 | Transition 2→3 (`:577`). Cast time not in script (`:578`). |
| `SPELL_OOZE_VARIABLE` / `SPELL_GAS_VARIABLE` | 74118 / 74119 | Heroic transition, **25-man only** (`:694-716`); half the raid each. |
| `SPELL_UNBOUND_PLAGUE` | 70911 | Heroic only (`:310-311`); with searcher 70917, Plague Sickness 70953, protection 70955. Target: not the tank, within 45 yd (`:195`). |
| `SPELL_MUTATED_PLAGUE` | 72451 | P3, on current victim (`:659-660`). |
| `SPELL_GASEOUS_BLOAT` | 70672 | Gas Cloud, cast with 10 stacks (`:870`); explosion `SPELL_EXPUNGED_GAS` 70701 (`:1081`). |
| `SPELL_VOLATILE_OOZE_ADHESIVE` | 70447 | Volatile Ooze (`:847`); explosion `SPELL_OOZE_ERUPTION` 70492 (`:1173`). |
| `SPELL_BERSERK2` | 47008 | `icecrown_citadel.h:48`, cast at `:543`. |
| Mutated Transformation | 70311 / 71503 | 10-man / 25-man (`:1406-1408`), player-driven abomination. |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| `EVENT_BERSERK` | 47008 + `SAY_BERSERK` | 600 | - | all | `boss_professor_putricide.cpp:307` |
| `EVENT_SLIME_PUDDLE` | 70341 x2 | 10 | 35 | all phases, group ABILITIES | `boss_professor_putricide.cpp:308` / `:552` |
| `EVENT_UNSTABLE_EXPERIMENT` | 70351 + `EMOTE_UNSTABLE_EXPERIMENT` | 30-35 | 35-40 | P1 and P2; cancelled on entering P3 (`:730`) | `boss_professor_putricide.cpp:309` / `:558` |
| `EVENT_UNBOUND_PLAGUE` | 70911 + 70917 | 20 | 90 (3.5 retry when no valid target) | heroic only | `boss_professor_putricide.cpp:311` / `:625` / `:628` |
| `events.DelayEvents` | all group-ABILITIES events pushed by 24 (normal) / 49 (heroic: 24 + `heroicDelay` 25) | - | - | at each transition (80 %, 35 %) | `boss_professor_putricide.cpp:680-681` |
| `EVENT_MALLEABLE_GOO` | 70852 + `EMOTE_MALLEABLE_GOO` | 25-28 (normal) / 50-53 (heroic) after `ChangePhase()` 1→2 | 25-30 | P2 and P3 | `boss_professor_putricide.cpp:725` / `:651` |
| `EVENT_CHOKING_GAS_BOMB` | 71255 + `EMOTE_CHOKING_GAS_BOMB` | 35-40 (normal) / 60-65 (heroic) after `ChangePhase()` 1→2 | 35-40 | P2 and P3 | `boss_professor_putricide.cpp:726` / `:656` |
| `EVENT_MUTATED_PLAGUE` | 72451 on victim | 10 after `ChangePhase()` 2→3 (no heroic delay added) | 10 | P3; cast skipped when there is no victim (`:659`) | `boss_professor_putricide.cpp:731` / `:661` |
| `EVENT_GO_TO_TABLE` | 73170 + charge to table | 2.5 after `ChangePhase()` | - | normal only | `boss_professor_putricide.cpp:686` |
| `EVENT_TABLE_DRINK_STUFF` | Create Concoction (phase 2) / Guzzle Potions (phase 3) | 0 (normal) / 25 (heroic) after arriving at the table | - | both transitions | `boss_professor_putricide.cpp:463` |
| `EVENT_PHASE_TRANSITION` | kneel + `SAY_TRANSFORM_1` / `SAY_TRANSFORM_2` | drink cast time (not in script) + 2.25 after drink cast start | - | both transitions | `boss_professor_putricide.cpp:571` / `:578` |
| `EVENT_RESUME_ATTACK` | `REACT_AGGRESSIVE`, 71620 Tear Gas cancel, abomination despawn in P3 | 5.5 after `SAY_TRANSFORM_1`; 8.5 after `SAY_TRANSFORM_2` | - | both transitions | `boss_professor_putricide.cpp:594` / `:601` |
| `_newTargetSelectTimer` (ooze / gas cloud) | 70447 / 70672 cast | 1 after spawn / after each explosion / after Tear Gas | - | paused while the add has 71618 (`:815`) | `boss_professor_putricide.cpp:781` |

**Phase logic**
- Phases are a plain `uint8 _phase` (1, 2, 3; `:252`), not `EventMap` phases. `DamageTaken` sets `bChangePhase` + `REACT_PASSIVE` when HP is no longer above 80 % in phase 1 (`:403-406`) or above 35 % in phase 2 (`:409-412`). `ChangePhase()` then runs from `UpdateAI` only once the boss is not casting (`:529-537`). `ACTION_CHANGE_PHASE` (`icecrown_citadel.h:574`) is not used by this script.
- `ChangePhase()` (`:678-736`), both transitions: `events.DelayEvents(24s + heroicDelay, EVENT_GROUP_ABILITIES)` with `heroicDelay = IsHeroic() ? 25s : 0ms` (`:680-681`). Pending Slime Puddle, Unstable Experiment, Unbound Plague, Malleable Goo, Choking Gas Bomb and Mutated Plague events all move by +24 s (normal) / +49 s (heroic). Nothing is rescheduled from scratch.
- Normal: boss casts Tear Gas 71617 (`:685`), `EVENT_GO_TO_TABLE` at 2.5 s (`:686`), drinks immediately on arrival (`:463`).
- Heroic: no Tear Gas. `Talk(SAY_PHASE_TRANSITION_HEROIC)` (= 6, `:690`), two triggered Unstable Experiment casts (`:691-692`, one ooze + one gas cloud through the stage toggle at `:999-1000`), Ooze/Gas Variable on 25-man only (`:694-716`), immediate charge to the table (`:718`), then a 25 s wait before the drink cast (`:463`). Volatile Experiment is never cast.
- 1→2 (80 %): `_phase = 2` immediately (`:724`); new `EVENT_MALLEABLE_GOO` `randtime(25s, 28s) + heroicDelay` (`:725`) and `EVENT_CHOKING_GAS_BOMB` `randtime(35s, 40s) + heroicDelay` (`:726`), scheduled after the `DelayEvents` call so not pushed again. Drink = Create Concoction (`:570`); `Talk(SAY_TRANSFORM_1)` (= 7, `:593`) at cast time + 2.25 s; attack resumes 5.5 s later (`:594`).
- 2→3 (35 %): `_phase = 3` (`:729`); `events.CancelEvent(EVENT_UNSTABLE_EXPERIMENT)` (`:730`); `EVENT_MUTATED_PLAGUE` 10 s (`:731`). Drink = Guzzle Potions (`:577`); `Talk(SAY_TRANSFORM_2)` (= 8, `:600`) at cast time + 2.25 s; attack resumes 8.5 s later (`:601`), abomination is despawned (`:615-616`).
- Other texts: `SAY_AGGRO` = 4 (`:317`), `EMOTE_UNSTABLE_EXPERIMENT` = 5 (`:556`), `EMOTE_MALLEABLE_GOO` = 9 (`:638`, `:647`), `EMOTE_CHOKING_GAS_BOMB` = 10 (`:654`), `SAY_KILL` = 11 (`:339`), `SAY_BERSERK` = 12 (`:542`), `SAY_DEATH` = 13 (`:345`). Enum at `:30-51`.
- Mutated Plague during the 2→3 intermission: the boss is `REACT_PASSIVE` with no victim (`CreatureAI.cpp:377-378` drops the victim while passive), so the 10 s ticks at `:658-661` cast nothing until after `EVENT_RESUME_ATTACK`; the first real cast lands on the first 10 s grid tick (counted from `ChangePhase()`) after re-engage.

### 3.8 Blood Prince Council (npc 37970 Valanar, 37972 Keleseth, 37973 Taldaram)

**AC script:** `boss_blood_prince_council.cpp` — three AI classes: `boss_prince_kelesethAI` (base `ScriptedAI`, own `EventMap`, `:194`), `boss_prince_taldaramAI` (base `ScriptedAI`, own `EventMap`, `:460`), `boss_prince_valanarAI` (base `BossAI`, `DATA_BLOOD_PRINCE_COUNCIL`, `:749`). Valanar is the controller: he owns the Invocation of Blood rotation and the shared-health handover (`:1005-1036`). `NPC_BLOOD_ORB_CONTROLLER` 38008 is only registered in the instance (`instance_icecrown_citadel.cpp:220`) and is not used by any script logic. Helper/add AIs and spell scripts in the same file that matter for timing: `npc_blood_queen_lana_thelAI` (intro RP, `:1098`), `npc_kinetic_bombAI` (`NullCreatureAI`, `:1383`), `npc_ball_of_flameAI` (`:1278`), `npc_dark_nucleusAI` (`:1201`), `ShockVortexExplodeEvent` (`:170`), `spell_taldaram_glittering_sparks` (`:1509`), `spell_taldaram_summon_flame_ball` (`:1525`).
**Scheduling:** `EventMap` everywhere: one map per prince (`events.ScheduleEvent` with chrono literals and two-arg min,max; repeats are fresh `ScheduleEvent` calls, no `Repeat`), `_events` in the intro NPC (`:1135`) and in the Kinetic Bomb (`_events.RescheduleEvent`, `:1409`, `:1426`, `:1436`). `BasicEvent`s on `me->m_Events.AddEventAtOffset` for the stand-up roar (1 s, `:384`, `:658`, `:961`) and the Shock Vortex explosion (4.5 s, `:911`). Raw `uint16 timer` (1000 ms) in the Dark Nucleus (`:1247-1249`). No `TaskScheduler`. Each prince skips event execution while casting (`:411`, `:688`, `:1000`).

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_INVOCATION_OF_BLOOD_VALANAR` | 70952 | Cast on self at `:968`. Handover visual 71070 (`:1021`). |
| `SPELL_INVOCATION_OF_BLOOD_KELESETH` | 70981 | `:390`. Handover visual 71080 (`:1015`). |
| `SPELL_INVOCATION_OF_BLOOD_TALDARAM` | 70982 | `:664`. Handover visual 71081 (`:1018`). |
| `SPELL_SHADOW_PRISON` / `_DAMAGE` / `_DUMMY` | 72998 / 72999 / 73001 | Heroic only (`:283-284`, `:547-548`, `:843-847`); damage on each tick while moving (`:1476-1478`). |
| `SPELL_SHADOW_RESONANCE` | 71943 | Keleseth, summons Dark Nucleus (`:422`); nucleus resist aura 71822 (`:1220`, `:1255`). |
| `SPELL_SHADOW_LANCE` / `SPELL_EMPOWERED_SHADOW_LANCE` | 71405 / 71815 | Keleseth filler via `DoSpellAttackIfReady` (`:427`), no event. |
| `SPELL_GLITTERING_SPARKS` | 71806 | Taldaram on victim (`:698`); script casts the effect-value spell triggered (`:1516`). |
| `SPELL_CONJURE_FLAME` / `SPELL_CONJURE_EMPOWERED_FLAME` | 71718 / 72040 | Taldaram (`:709`, `:704`). |
| `SPELL_KINETIC_BOMB_TARGET` / `SPELL_KINETIC_BOMB` | 72053 / 72080 | Valanar casts 72053 on a random player (`:1044`); the summoned target NPC casts 72080 with Valanar as original caster (`:908`). Explosion 72052, knockback 72087. |
| `SPELL_SHOCK_VORTEX` / `SPELL_EMPOWERED_SHOCK_VORTEX` | 72037 / 72039 | Valanar (`:1059`, `:1052`); vortex NPC periodic 71945 after 4.5 s (`:911`, `:177`). |
| `SPELL_BERSERK` | 26662 | `icecrown_citadel.h:47`; each prince casts it (`:417`, `:694`, `:1038`). |
| Orb Whisperer threshold | - | `RAID_MODE<uint32>(23000, 25000, 23000, 25000)` damage limit (`:356`, `:630`, `:933`, `:1365`); achievement only. |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| `EVENT_INTRO_1` (intro NPC) | `SAY_INTRO_2`, princes get `ACTION_STAND_UP` (attackable) | 14 after `SAY_INTRO_1` | - | first time a player comes within 100 yd | `boss_blood_prince_council.cpp:1135` |
| `EVENT_BERSERK` (Keleseth) | 26662 + `EMOTE_KELESETH_BERSERK` | 600 | - | all | `boss_blood_prince_council.cpp:281` |
| `EVENT_SHADOW_RESONANCE` (Keleseth) | 71943 + `SAY_KELESETH_SPECIAL` | 10-15 | 10-15 | all | `boss_blood_prince_council.cpp:282` / `:423` |
| `EVENT_BERSERK` (Taldaram) | 26662 + `EMOTE_TALDARAM_BERSERK` | 600 | - | all | `boss_blood_prince_council.cpp:544` |
| `EVENT_GLITTERING_SPARKS` (Taldaram) | 71806 | 12-15 | 15-25 | all | `boss_blood_prince_council.cpp:545` / `:699` |
| `EVENT_CONJURE_FLAME` (Taldaram) | 71718, or 72040 when empowered; `SAY_TALDARAM_SPECIAL` | 20 | 20-25 (not empowered) / 15 (empowered) | empowerment checked when the event fires | `boss_blood_prince_council.cpp:546` / `:710` / `:705` |
| `EVENT_BERSERK` (Valanar) | 26662 + `SAY_VALANAR_BERSERK` | 600 | - | all | `boss_blood_prince_council.cpp:839` |
| `EVENT_KINETIC_BOMB` (Valanar) | 72053 + `SAY_VALANAR_SPECIAL` | 18-24 | 20.5 (25-man) / 30.5 (10-man) | `Is25ManRaid()` | `boss_blood_prince_council.cpp:840` / `:1047` |
| `EVENT_SHOCK_VORTEX` (Valanar) | 72039 + `EMOTE_VALANAR_SHOCK_VORTEX` when empowered, else 72037 on a random target | 15-20 | 30 (empowered) / 18-23 (not empowered) | empowerment checked when the event fires | `boss_blood_prince_council.cpp:841` / `:1054` / `:1060` |
| `EVENT_INVOCATION_OF_BLOOD` (Valanar) | health handover + next prince empowered | 45 | 46 | all | `boss_blood_prince_council.cpp:842` / `:1035` |
| `ShockVortexExplodeEvent` | 71945 on the vortex NPC | 4.5 after summon | - | normal Shock Vortex | `boss_blood_prince_council.cpp:911` |
| `EVENT_BOMB_DESPAWN` (Kinetic Bomb) | despawn | 60 after spawn; 1 after explosion | - | - | `boss_blood_prince_council.cpp:1409` / `:1426` |
| `EVENT_CONTINUE_FALLING` (Kinetic Bomb) | resumes falling | 3 after each knock-up | - | - | `boss_blood_prince_council.cpp:1436` |

**Phase logic**
- No HP or timer phases. The only state is which prince is empowered (`_isEmpowered` per AI). Non-empowered princes take no damage, only threat (`:341-349`, `:615-623`, `:918-926`).
- Pull: Valanar runs `DoAction(ACTION_CAST_INVOCATION)` (`:833`) and says `SAY_VALANAR_INVOCATION` (= 0, `:966-967`); Keleseth and Taldaram run `ACTION_REMOVE_INVOCATION` (`:279`, `:542`). Rotation order is fixed at pull: Valanar, then `RAND(Keleseth, Taldaram)`, then the remaining one, cycling (`:834-837`, `:1009-1010`).
- `EVENT_INVOCATION_OF_BLOOD` (45 s, then every 46 s): `next->SetHealth(current->GetHealth())`, `current` gets `ACTION_REMOVE_INVOCATION` and 1 HP, `current` casts the visual 71080 / 71081 / 71070 (`:1029-1032`), `next->AI()->Talk(1)` (`:1033`) = `EMOTE_KELESETH_INVOCATION` / `EMOTE_TALDARAM_INVOCATION` / `EMOTE_VALANAR_INVOCATION` (all = 1, `:35`, `:43`, `:52`). The empowering aura and `SAY_*_INVOCATION` (= 0) happen in the next prince's `SpellHit` of the visual (`:366-370`, `:640-644`, `:943-947`), i.e. after the visual's travel time (not in script).
- No events are cancelled or rescheduled on a switch. Shock Vortex and Conjure Flame keep their running timer and pick the empowered or normal variant when they fire (`:1050`, `:702`).
- Heroic: Shadow Prison aura on all three princes plus 73001 on Valanar (`:284`, `:548`, `:845-846`).
- Other texts: Keleseth `SAY_KELESETH_SPECIAL` = 2 (`:421`), `EMOTE_KELESETH_BERSERK` = 4 (`:418`), `SAY_KELESETH_DEATH` = 5 (`:311`); Taldaram `SAY_TALDARAM_SPECIAL` = 2 (`:712`), `EMOTE_TALDARAM_FLAME` = 3 with target (`:605`), `EMOTE_TALDARAM_BERSERK` = 5 (`:695`), `EMOTE_TALDARAM_DEATH` = 6 (`:570`); Valanar `SAY_VALANAR_SPECIAL` = 2 (`:1045`), `EMOTE_VALANAR_SHOCK_VORTEX` = 3 (`:1053`), `SAY_VALANAR_BERSERK` = 5 (`:1039`), `SAY_VALANAR_DEATH` = 6 (`:869`); intro NPC `SAY_INTRO_1` = 0 (`:1133`), `SAY_INTRO_2` = 1 (`:1165`). Enum at `:27-58`.

### 3.9 Blood-Queen Lana'thel (npc 37955)

**AC script:** `boss_blood_queen_lana_thel.cpp` — AI class `boss_blood_queen_lana_thelAI` (base `BossAI`, `DATA_BLOOD_QUEEN_LANA_THEL`). Helper/add AIs and spell scripts in the same file that matter for timing: `spell_blood_queen_frenzied_bloodthirst_aura` (emote on apply, mind control on expiry, `:725-763`), `spell_blood_queen_vampiric_bite` (player bite: removes Bloodthirst, applies Essence, `:795-870`), `spell_blood_queen_bloodbolt` (air-phase bolt targeting, `:688-723`), `spell_blood_queen_pact_of_the_darkfallen` (pact removal when all linked players are within 5 yd, `:624-656`). No add AIs.
**Scheduling:** `EventMap` only (`events.ScheduleEvent` with chrono literals and two-arg min,max; repeats are fresh `ScheduleEvent` calls; `events.RescheduleEvent` on landing, `:320-321`). The air phase is driven by `MovementInform` point ids (`:296-330`), not by event phases. No `TaskScheduler`, no raw diff timers. Events are skipped while casting (`:339-340`).

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_VAMPIRIC_BITE` | 71726 | Boss bite, once per fight (`:353`). No `RAID_MODE` in this file; variants via `GetSpellIdForDifficulty` (`:91-93`, `:838`). |
| `SPELL_ESSENCE_OF_BLOOD_QUEEN` / `_PLR` | 70867 / 70879 | Boss-bite essence / player-bite essence (`:840`). |
| `SPELL_FRENZIED_BLOODTHIRST` | 70877 | Application is not in script; on expiry → 70923 (`:744-754`). |
| `SPELL_UNCONTROLLABLE_FRENZY` | 70923 | Mind control (`:754`). |
| `SPELL_BLOOD_MIRROR_DAMAGE` / `_VISUAL` / `_DUMMY` | 70821 / 71510 / 70838 | Tank ↔ closest player link (`:398-400`). |
| `SPELL_DELIRIOUS_SLASH` | 71623 | On the mirror target if within 10 yd, else on the victim (`:413-426`). |
| `SPELL_PACT_OF_THE_DARKFALLEN` | 71340 | 2 targets 10-man, 3 targets 25-man (`:441`); damage 71341, heroic +0.2 multiplier (`:612-613`). |
| `SPELL_SWARMING_SHADOWS` | 71264 | 1 random non-tank, non-pact target (`:462-471`). |
| `SPELL_TWILIGHT_BLOODBOLT` | 71818 | 2 targets 10-man, 4 targets 25-man (`:489-491`); air-phase version 71446 (`:715`). |
| `SPELL_INCITE_TERROR` | 73070 | Fear at room centre before take-off (`:304`). |
| `SPELL_BLOODBOLT_WHIRL` | 71772 | Air phase (`:310`). |
| `SPELL_PRESENCE_OF_THE_DARKFALLEN_*` | 70994 / 70995 / 71952 | Cast on every bitten target (`:357-358`, `:860-861`). |
| `SPELL_BERSERK` | 26662 | `icecrown_citadel.h:47`, cast at `:347`. |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| `EVENT_BERSERK` | 26662 + `EMOTE_BERSERK_RAID` + `SAY_BERSERK` | 330 | - | all | `boss_blood_queen_lana_thel.cpp:215` |
| `EVENT_VAMPIRIC_BITE` | 71726 on highest-threat non-tank, non-mirror, non-vampire; `SAY_VAMPIRIC_BITE` | 15 | none (never rescheduled) | all | `boss_blood_queen_lana_thel.cpp:216` |
| `EVENT_BLOOD_MIRROR` | link check | 2.5 | 2.5 | all | `boss_blood_queen_lana_thel.cpp:217` / `:408` (`:392`) |
| `EVENT_DELIRIOUS_SLASH` | 71623 | 10-12 | 20-24; 5 retry when passive or no target in 10 yd | ground | `boss_blood_queen_lana_thel.cpp:218` / `:427` / `:423`, `:430` |
| `EVENT_PACT_OF_THE_DARKFALLEN` | 71340 + `SAY_PACT_OF_THE_DARKFALLEN` | 20 | 30; 5 retry when passive or fewer than 2 targets | ground | `boss_blood_queen_lana_thel.cpp:219` / `:447` / `:450`, `:453` |
| `EVENT_SWARMING_SHADOWS` | 71264 + `EMOTE_SWARMING_SHADOWS` (target) + `SAY_SWARMING_SHADOWS` | 30 | 30; 5 retry when passive | ground | `boss_blood_queen_lana_thel.cpp:220` / `:474` / `:477` |
| `EVENT_TWILIGHT_BLOODBOLT` | 71818 + 71445 | 15-25 | 10-15; 5 retry when passive | ground | `boss_blood_queen_lana_thel.cpp:221` / `:493` / `:496` |
| `EVENT_AIR_PHASE` | stop attacking, `REACT_PASSIVE`, walk to centre | 124 (10-man) / 127 (25-man) | 120 (10-man) / 100 (25-man), scheduled on arrival at the centre | `Is25ManRaid()` | `boss_blood_queen_lana_thel.cpp:222` / `:305` |
| Incite Terror | 73070 | on arrival at `POINT_CENTER` | every air phase | - | `boss_blood_queen_lana_thel.cpp:304` |
| `EVENT_AIR_START_FLYING` | take-off to `airPos` | 2.5 after arrival at centre | - | - | `boss_blood_queen_lana_thel.cpp:306` |
| Bloodbolt Whirl | 71772 + `SAY_AIR_PHASE` | on arrival at `POINT_AIR` | - | - | `boss_blood_queen_lana_thel.cpp:310-311` |
| `EVENT_AIR_FLY_DOWN` | land at centre | 7 after arrival at `POINT_AIR` | - | - | `boss_blood_queen_lana_thel.cpp:312` |
| Landing reschedule: Pact | `RescheduleEvent(EVENT_PACT_OF_THE_DARKFALLEN)` | 5 after `POINT_GROUND` | then 30 | - | `boss_blood_queen_lana_thel.cpp:320` |
| Landing reschedule: Swarming Shadows | `RescheduleEvent(EVENT_SWARMING_SHADOWS)` | 20 after `POINT_GROUND` | then 30 | - | `boss_blood_queen_lana_thel.cpp:321` |

**Phase logic**
- No HP phases. Ground phase ↔ air phase is purely timed: `EVENT_AIR_PHASE` at 124 s (10-man) / 127 s (25-man) (`:222`), then 120 s / 100 s measured from her arrival at the centre (`:305`).
- Air sequence: `EVENT_AIR_PHASE` → `AttackStop`, `REACT_PASSIVE`, `MovePoint(POINT_CENTER)` (`:499-501`) → on arrival Incite Terror, next `EVENT_AIR_PHASE`, `EVENT_AIR_START_FLYING` 2.5 s (`:304-306`) → `MoveTakeoff` (`:510`) → at `POINT_AIR` Bloodbolt Whirl + `Talk(SAY_AIR_PHASE)` (= 7) + `EVENT_AIR_FLY_DOWN` 7 s (`:309-312`) → `MoveLand` (`:513`) → at `POINT_GROUND` `REACT_AGGRESSIVE`, `RescheduleEvent(EVENT_PACT_OF_THE_DARKFALLEN, 5s)` and `RescheduleEvent(EVENT_SWARMING_SHADOWS, 20s)` (`:315-321`).
- Nothing is cancelled on take-off. While she is `REACT_PASSIVE`, Delirious Slash, Pact, Swarming Shadows and Twilight Bloodbolt re-queue themselves every 5 s (`:430`, `:453`, `:477`, `:496`). Only Pact and Swarming Shadows are reset on landing; Twilight Bloodbolt and Delirious Slash resume on their 5 s retry grid.
- Bite chain: at 15 s the boss bites once (`:216`, `:349-361`) and never again. The bitten player gets Essence (DBC), later Frenzied Bloodthirst (application not in script). On Bloodthirst apply: `Talk(EMOTE_BLOODTHIRST, target)` (= 3, `:738`). If the player bites someone (`spell_blood_queen_vampiric_bite`, `:825-856`): Bloodthirst is removed and Essence 70879 re-applied on the biter, and the bitten player is recorded as a vampire (`:855`); how the bitten player receives Essence is not in script. If Bloodthirst expires (`AURA_REMOVE_BY_EXPIRE`): `Talk(SAY_MIND_CONTROL)` (= 2) and Uncontrollable Frenzy 70923 (`:744-754`). Vampires cannot be bitten (`:813-816`).
- Other texts: `SAY_AGGRO` = 0 (`:227`), `SAY_VAMPIRIC_BITE` = 1 (`:355`), `SAY_SWARMING_SHADOWS` = 4 (`:470`), `EMOTE_SWARMING_SHADOWS` = 5 (`:469`), `SAY_PACT_OF_THE_DARKFALLEN` = 6 (`:444`), `SAY_KILL` = 8 (`:293`), `SAY_BERSERK` = 10 (`:346`), `SAY_DEATH` = 11 (`:239`), `EMOTE_BERSERK_RAID` = 12 (`:345`). `SAY_WIPE` = 9 is defined (`:40`) but never used. Enum at `:29-44`.

### 3.10 Valithria Dreamwalker (npc 36789)

**AC script:** `boss_valithria_dreamwalker.cpp` — AI class `boss_valithria_dreamwalkerAI` (base `ScriptedAI`, `boss_valithria_dreamwalker.cpp:283`). Valithria never enters combat herself (`:424`); the encounter state lives on `npc_green_dragon_combat_triggerAI` (base `BossAI`, `DATA_VALITHRIA_DREAMWALKER`, `:486-488`). Helper AIs that matter for timing: `npc_the_lich_king_controllerAI` (`ScriptedAI`, `:573`, npc 38153 — starts all add-wave timer auras), `npc_risen_archmageAI` (`:662`), `npc_blazing_skeletonAI` (`:870`), `npc_suppresserAI` (`:926`), `npc_blistering_zombieAI` (`:977`), `npc_gluttonous_abominationAI` (`:1042`), `npc_valithria_cloudAI` (`:806`), `npc_valithria_portalAI` (`:773`). Spell scripts that matter: `spell_dreamwalker_decay_periodic_timer_aura` (`:1191-1231`, shrinks wave interval), `spell_dreamwalker_summoner` (`:1233`), `spell_dreamwalker_summon_suppresser_aura` (`:1277`), `spell_dreamwalker_summon_portal` (`:1100`).
**Scheduling:** private `EventMap _events` on every AI (`_events.ScheduleEvent`) with chrono literals (`15s`, `7min`, `3500ms`) and two-arg min,max ranges (`45s, 48s`); no `Repeat`, no `TaskScheduler`. `BasicEvent`s through `m_Events.AddEventAtOffset` for portal opening (`DelayedCastEvent`/`AuraRemoveEvent`, `:405-411`), Column of Frost damage (`:712`) and wipe cleanup (`ValithriaDespawner`, `:555`). One raw `uint16 timer` on the Blistering Zombie (`:985`, `:1001`). Add-wave cadence is NOT an EventMap repeat: the controller casts five periodic "timer" auras once (`:594-598`, `:626-640`) and an AuraScript rewrites the periodic timer each tick (`:1217-1222`).

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_PRE_SUMMON_DREAM_PORTAL` | 72224 | Cast by Valithria `_portalCount` times, triggered (`:444-445`); `_portalCount = RAID_MODE(3, 8, 3, 8)` (`:286`). Used on all difficulties in the script. |
| `SPELL_PRE_SUMMON_NIGHTMARE_PORTAL` | 72480 | Enum only (`:56`); never cast by the script. Spell script maps 72224 -> 71301, anything else -> 71977 (`:1111`). |
| `SPELL_SUMMON_DREAM_PORTAL` / `SPELL_SUMMON_NIGHTMARE_PORTAL` | 71305 / 71987 | Cast by the pre-effect trigger NPC (38186 / 38429) 15 s after it spawns, original caster = Valithria (`:405`, `:410`, cast at `:180`). |
| `SPELL_DREAMWALKERS_RAGE` | 71189 | Cast (non-triggered) when healed to 100 % (`:339`). |
| `SPELL_DREAM_SLIP` | 71196 | 3.5 s after 100 % (`:340`, `:449`). |
| `SPELL_TIMER_GLUTTONOUS_ABOMINATION` | 70915 | Periodic wave aura, decay 3000 ms/tick (`:1202-1203`). |
| `SPELL_TIMER_SUPPRESSER` | 70912 | Periodic wave aura, decay 2000 ms/tick (`:1205-1206`); each tick = 2 summoners x 3 `SPELL_SUMMON_SUPPRESSER` 70936 (`:1303-1308`). |
| `SPELL_TIMER_BLISTERING_ZOMBIE` | 70914 | Periodic wave aura, decay 1000 ms/tick (default branch `:1208-1209`). |
| `SPELL_TIMER_RISEN_ARCHMAGE` | 70916 | Periodic wave aura, decay 1000 ms/tick (default branch `:1208-1209`). |
| `SPELL_TIMER_BLAZING_SKELETON` | 70913 | Periodic wave aura, decay 5000 ms/tick (`:1199-1200`). |
| `SPELL_FROSTBOLT_VOLLEY` | 70759 | Risen Archmage. |
| `SPELL_MANA_VOID` | 71179 | Risen Archmage, random mana user > 15 yd (`:164`, `:739-740`); void NPC despawns after 36 s (`:714`). |
| `SPELL_COLUMN_OF_FROST` / `_DAMAGE` | 70704 / 70702 | Damage cast 2 s after the column NPC spawns (`:712`). |
| `SPELL_FIREBALL` | 70754 | Blazing Skeleton, only when victim is out of melee (`:896-897`). |
| `SPELL_LEY_WASTE` | 69325 | Blazing Skeleton ("Lay Waste"). |
| `SPELL_SUPPRESSION` | 70588 | Suppresser, cast whenever idle in melee range of Valithria (`:961-962`); no timer. |
| `SPELL_ACID_BURST` | 70744 | Blistering Zombie on lethal damage (`:1000`), despawn 750 ms + 2 s later (`:1001`, `:1015`). |
| `SPELL_GUT_SPRAY` | 70633 | Gluttonous Abomination. |
| `SPELL_ROT_WORM_SPAWNER` | 70675 | Abomination death (`:1064`). |
| `SPELL_EMERALD_VIGOR` | 70873 | Cloud explodes 500 ms after a player is within 5 yd (`:836-837`, `:846`). |
| `SPELL_TWISTED_NIGHTMARE` | 71941 | Enum only (`:101`). |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| `EVENT_INTRO_TALK` | `Talk(SAY_VALITHRIA_ENTER_COMBAT)` | 15 | - | all | `boss_valithria_dreamwalker.cpp:319` |
| `EVENT_DREAM_PORTAL` | 72224 x RAID_MODE(3,8,3,8); portals open 15 s later | 45-48 | 45-48 | all | `boss_valithria_dreamwalker.cpp:320`, `:446`; open delay `:405`/`:410` |
| `EVENT_BERSERK` | `Talk(SAY_VALITHRIA_BERSERK)` only, no spell cast in the handler (`:438-440`) | 420 | - | `IsHeroic()` | `boss_valithria_dreamwalker.cpp:322` |
| `EVENT_DREAM_SLIP` | 71196 | 3.5 after 100 % HP | - | win | `boss_valithria_dreamwalker.cpp:340` |
| `EVENT_GLUTTONOUS_ABOMINATION_SUMMONER` | cast timer aura 70915 | 5 (aura start) | aura period: not in script; shrinks 3 s per tick from the 3rd interval, floor 5 s | all | `boss_valithria_dreamwalker.cpp:594`; decay `:1203`, `:1220` |
| `EVENT_SUPPRESSER_SUMMONER` | cast timer aura 70912 | 10 (aura start) | aura period: not in script; shrinks 2 s per tick, floor 5 s | all | `boss_valithria_dreamwalker.cpp:595`; decay `:1206`, `:1220` |
| `EVENT_BLISTERING_ZOMBIE_SUMMONER` | cast timer aura 70914 | 15 (aura start) | aura period: not in script; shrinks 1 s per tick, floor 5 s | all | `boss_valithria_dreamwalker.cpp:596`; decay `:1209`, `:1220` |
| `EVENT_RISEN_ARCHMAGE_SUMMONER` | cast timer aura 70916 | 20 (aura start) | aura period: not in script; shrinks 1 s per tick, floor 5 s | all | `boss_valithria_dreamwalker.cpp:597`; decay `:1209`, `:1220` |
| `EVENT_BLAZING_SKELETON_SUMMONER` | cast timer aura 70913 | 30 (aura start) | aura period: not in script; shrinks 5 s per tick, floor 5 s | all | `boss_valithria_dreamwalker.cpp:598`; decay `:1200`, `:1220` |
| Archmage `EVENT_FROSTBOLT_VOLLEY` | 70759 | 5-15 | 8-15 | per add | `boss_valithria_dreamwalker.cpp:677`, `:736` |
| Archmage `EVENT_MANA_VOID` | 71179 | 20-25 | 20-25 | per add | `boss_valithria_dreamwalker.cpp:678`, `:741` |
| Archmage `EVENT_COLUMN_OF_FROST` | 70704 | 10-20 | 15-25 | per add | `boss_valithria_dreamwalker.cpp:679`, `:746` |
| Skeleton `EVENT_FIREBALL` | 70754 | 2-4 | 2-4 | per add | `boss_valithria_dreamwalker.cpp:879`, `:898` |
| Skeleton `EVENT_LEY_WASTE` | 69325 | 15-20 | 15-20 | per add | `boss_valithria_dreamwalker.cpp:880`, `:902` |
| Abomination `EVENT_GUT_SPRAY` | 70633 | 10-13 | 10-13 | per add | `boss_valithria_dreamwalker.cpp:1051`, `:1081` |
| Cloud `EVENT_CHECK_PLAYER` | proximity poll | 0.75 | 0.75 | dream phase | `boss_valithria_dreamwalker.cpp:816`, `:839` |

Wave interval formula (`:1217-1222`): `interval = max(5000, amplitude - (tickNumber - 1) * decayRate)`; script comment `:1215-1216`: "first two intervals are full length, decay starts from the third". `amplitude` comes from the spell data (not in script).

**Phase logic**
- No phases. Combat starts when the trigger NPC enters combat (`:508-533`): sets `IN_PROGRESS` (`:524`), sends `DoAction(ACTION_ENTER_COMBAT = 1)` to Valithria (`:526`) and to the Lich King controller (`:529`), which does `Talk(SAY_LICH_KING_INTRO = 0)` (`:592`) and schedules the five summoner events (`:594-598`). Healing Valithria before the pull also pulls the nearest archmage (`:349-353`).
- Valithria starts at 50 % health (`:294`).
- Healed above 75 %: `Talk(SAY_VALITHRIA_75_PERCENT = 2)` once (`:344-347`).
- Damaged below 25 %: `Talk(SAY_VALITHRIA_25_PERCENT = 3)` once (`:358-363`).
- Lethal damage: `Talk(SAY_VALITHRIA_DEATH = 4)`, trigger gets `ACTION_DEATH = 3` -> boss state `NOT_STARTED`, despawner after 5 s (`:366-375`, `:552-557`).
- Healed to 100 %: `Talk(SAY_VALITHRIA_SUCCESS = 7)`, cast 71189, `EVENT_DREAM_SLIP` 3.5 s, Lich King controller evades (`:332-342`).
- Each portal event: `Talk(SAY_VALITHRIA_DREAM_PORTAL = 1)` only when `!IsHeroic()` (`:442-443`).
- Berserk (heroic, 420 s): `Talk(SAY_VALITHRIA_BERSERK = 6)` (`:439`).
- No event is cancelled or rescheduled mid-fight; `_events.Reset()` only on `Reset`/`ACTION_ENTER_COMBAT` (`:293`, `:318`, `:583`, `:593`).

### 3.11 Sindragosa (npc 36853)

**AC script:** `boss_sindragosa.cpp` — AI class `boss_sindragosaAI` (base `BossAI`, `boss_sindragosa.cpp:269`). Helpers that matter for timing: `npc_ice_tombAI` (`NullCreatureAI`, `:687`, asphyxiation timer), `FrostBombExplosion` BasicEvent (`:183`, `:479`), `IceTombSummonEvent` (`:200`, `:1081`); spell scripts `spell_sindragosa_unchained_magic` (`:861`, target counts), `spell_sindragosa_frost_beacon_aura` (`:977`), `spell_sindragosa_mystic_buffet` (`:1123`, LoS filter), `spell_sindragosa_icy_grip` (`:923`). Spinestalker/Rimefang (`:1179`, `:1312`) are pre-boss frostwyrms in the same file.
**Scheduling:** `BossAI::events` `EventMap` only: `events.ScheduleEvent` / `RescheduleEvent` with chrono literals (`50s`, `33s + 500ms`) and two-arg min,max ranges; one event group `EVENT_GROUP_LAND_PHASE = 1` (`:143`) cancelled with `CancelEventGroup` (`:585`); `DelayEventsToMax` after Tail Smash / Frost Breath / Icy Grip (`:524`, `:533`, `:548`). No `Repeat`, no `TaskScheduler`. BasicEvents via `m_Events.AddEventAtOffset` (Frost Bomb explosion 5500 ms `:479`, Ice Tomb summon 500 ms `:1081`). Raw `uint` diff timers only in `npc_ice_tomb` (`_existenceCheckTimer` 1000, `_asphyxiationTimer` 22500, `:692-693`).

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_FROST_AURA` | 70084 | On pull (`:339`). |
| `SPELL_PERMAEATING_CHILL` | 70109 | On pull (`:340`); procs only vs Sindragosa (`:893`). |
| `SPELL_CLEAVE` | 19983 | |
| `SPELL_TAIL_SMASH` | 71077 | |
| `SPELL_FROST_BREATH_P1` / `_P2` | 69649 / 73061 | P2 ID once `_isThirdPhase` (`:532`). |
| `SPELL_UNCHAINED_MAGIC` | 69762 | Targets: up to 3 healers + 3 dps on 25-man, 1 + 1 on 10-man (`:870-878`). |
| `SPELL_INSTABILITY` / `SPELL_BACKLASH` | 69766 / 69770 | Backlash on Instability expiry (`:913-914`). |
| `SPELL_ICY_GRIP` | 70117 | Skips players out of LoS or with tank marker (`:935`). |
| `SPELL_BLISTERING_COLD` | 70123 | 1 s after Icy Grip (`:549`). |
| `SPELL_ICE_TOMB_TARGET` | 69712 | Air phase, max targets `RAID_MODE(2, 5, 2, 6)` (`:423`). |
| `SPELL_FROST_BEACON` | 70126 | Cast directly in phase 3, one target (`:652`). |
| `SPELL_ICE_TOMB_DAMAGE` | 70157 | From beacon periodic (`:990`). |
| `SPELL_ASPHYXIATION` | 71665 | 22.5 s after the tomb NPC is created (`:693`, `:746-754`). |
| `SPELL_FROST_BOMB_TRIGGER` / `SPELL_FROST_BOMB` | 69846 / 69845 | 4 per air phase (`:619`); explosion 5.5 s after the bomb NPC spawns (`:479`). |
| `SPELL_MYSTIC_BUFFET` | 70128 | Cast on self at phase 3 (`:642`); stack aura resolved via `GetSpellIdForDifficulty(70127)` (`:492`). |
| `SPELL_BERSERK` | 26662 (`icecrown_citadel.h:47`) | 10 min (`:327`, `:513`). |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| `EVENT_BERSERK` | 26662 + `EMOTE_BERSERK_RAID`, `SAY_BERSERK` | 600 | - | all | `boss_sindragosa.cpp:327` |
| `EVENT_AIR_PHASE` | take off, `SAY_AIR_PHASE` | 50 | 110 (from take-off) | until 35 % (`CancelEvent` `:460`) | `boss_sindragosa.cpp:328`, `:586` |
| `EVENT_CLEAVE` | 19983 | 10 | 10-15 | ground (group 1) | `boss_sindragosa.cpp:329`, `:517` |
| `EVENT_TAIL_SMASH` | 71077 | 20 | 22-27 | ground | `boss_sindragosa.cpp:330`, `:526` |
| `EVENT_FROST_BREATH` | 69649 / 73061 | 8-12 | 20-25 | ground | `boss_sindragosa.cpp:331`, `:535` |
| `EVENT_UNCHAINED_MAGIC` | 69762 + `SAY_UNCHAINED_MAGIC` | 9-14 | 30-35 | ground | `boss_sindragosa.cpp:332`, `:544` |
| `EVENT_ICY_GRIP` | 70117 | 33.5 | none before 35 %; 65-70 from Blistering Cold in phase 3 | ground; repeat only `_isThirdPhase` | `boss_sindragosa.cpp:333`, `:558` |
| `EVENT_BLISTERING_COLD` | 70123 + `EMOTE_WARN_BLISTERING_COLD` | Icy Grip + 1 | - | ground | `boss_sindragosa.cpp:549` |
| `EVENT_BLISTERING_COLD_YELL` | `SAY_BLISTERING_COLD` | Blistering Cold + 5 | - | ground | `boss_sindragosa.cpp:556` |
| Air: Ice Tomb targets | 69712, RAID_MODE(2,5,2,6) targets | on arrival at air position | once per air phase | air | `boss_sindragosa.cpp:423` |
| `EVENT_FROST_BOMB` | 69846 | arrival + 7 | 6 (bombs 1-3); 4 bombs total | air | `boss_sindragosa.cpp:426`, `:622` |
| `EVENT_LAND` | fly back | 4th bomb + 5.5 | - | air | `boss_sindragosa.cpp:620` |
| Landing: `EVENT_CLEAVE` | 19983 | 13-15 after `EVENT_LAND_GROUND` | 10-15 | ground | `boss_sindragosa.cpp:629` |
| Landing: `EVENT_TAIL_SMASH` | 71077 | 19-23 | 22-27 | ground | `boss_sindragosa.cpp:630` |
| Landing: `EVENT_FROST_BREATH` | 69649 / 73061 | 7-10 | 20-25 | ground | `boss_sindragosa.cpp:631` |
| Landing: `EVENT_UNCHAINED_MAGIC` | 69762 | 12-17 | 30-35 | ground | `boss_sindragosa.cpp:632` |
| Landing: `EVENT_ICY_GRIP` | 70117 | 35-40 | see above | ground | `boss_sindragosa.cpp:633` |
| `EVENT_THIRD_PHASE_CHECK` | phase 3 start | 1 after HP <= 35 % | 5 while still airborne | HP <= 35 % | `boss_sindragosa.cpp:461`, `:645` |
| `EVENT_ICE_TOMB` (phase 3) | 70126 on one target + `EMOTE_WARN_FROZEN_ORB` | 7-10 after `SAY_PHASE_2` | 18-22 | phase 3 | `boss_sindragosa.cpp:640`, `:656` |
| Phase 3 Icy Grip | 70117 | 35-40 after `SAY_PHASE_2` (reschedule) | 65-70 after each Blistering Cold | phase 3 | `boss_sindragosa.cpp:641`, `:558` |
| Icy Grip pushes Ice Tomb | reschedule Ice Tomb to 7 if due in < 7 | - | - | phase 3 | `boss_sindragosa.cpp:550-551` |
| Ice Tomb pushes Icy Grip | reschedule Icy Grip to 8 if due in < 8 | - | - | phase 3 | `boss_sindragosa.cpp:653-654` |
| Ice Tomb asphyxiation | 71665 | 22.5 after tomb spawn | - | any tomb | `boss_sindragosa.cpp:693` |

**Phase logic**
- Ground phase (DBM stage 1): all five ground abilities are in `EVENT_GROUP_LAND_PHASE`; pull values at `:329-333`. `Talk(SAY_AGGRO = 0)` (`:341`).
- Air phase (DBM stage 1.5): `EVENT_AIR_PHASE` at 50 s, then every 110 s measured from take-off (`:328`, `:586`). On take-off: `Talk(SAY_AIR_PHASE = 5)` (`:575`), `events.CancelEventGroup(EVENT_GROUP_LAND_PHASE)` (`:585`) - ground timers are discarded, not paused. Sequence: take-off (`:584`) -> fly to `SindragosaAirPos` (`:589`) -> on arrival Ice Tomb targets + first Frost Bomb in 7 s (`:423-426`) -> bombs at +7, +13, +19, +25 (`:622`) -> `EVENT_LAND` 5.5 s after the 4th (`:619-620`) -> fly to `SindragosaFlyInPos` (`:626`) -> `EVENT_LAND_GROUND` reschedules all ground abilities with fresh values (`:629-633`) and starts the descent (`:634`) -> `POINT_LAND_GROUND` sets `_isInAirPhase = false` and re-engages (`:435-443`). Fixed part of the air phase inside the script = 30.5 s between arrival and departure (7 + 6 + 6 + 6 + 5.5); flight times are movement-driven (not in script).
- Cycle length: 110 s take-off to take-off (`:586`). Ground timers after a landing start at `EVENT_LAND_GROUND`, i.e. before the descent finishes.
- Phase 3 (DBM stage 2) at HP <= 35 % (`!HealthAbovePct(35)`, `:457`): `_isThirdPhase = true`, `events.CancelEvent(EVENT_AIR_PHASE)` (`:460`), `EVENT_THIRD_PHASE_CHECK` in 1 s (`:461`). If she is airborne the check repeats every 5 s (`:645`); otherwise `Talk(SAY_PHASE_2 = 6)` (`:639`), `EVENT_ICE_TOMB` 7-10 s (`:640`), `RescheduleEvent(EVENT_ICY_GRIP, 35-40 s)` (`:641`), cast Mystic Buffet 70128 (`:642`). Other ground timers keep running; Frost Breath switches to 73061 (`:532`).
- HP <= 20 % in phase 3: `Talk(EMOTE_WEAKENING = 101)` only when the weekly quest is active (`:466-470`).
- Other texts: `SAY_UNCHAINED_MAGIC = 1` (`:542`), `EMOTE_WARN_BLISTERING_COLD = 2` (`:554`), `SAY_BLISTERING_COLD = 3` (`:561`), `EMOTE_WARN_FROZEN_ORB = 7` (`:650`), `SAY_BERSERK = 9` + `EMOTE_BERSERK_RAID = 11` (`:511-512`), `SAY_KILL = 8` (`:364`), `SAY_DEATH = 10` (`:298`).

### 3.12 The Lich King (npc 36597)

**AC script:** `boss_the_lich_king.cpp` — AI class `boss_the_lich_kingAI` (base `BossAI`, `boss_the_lich_king.cpp:633`). Helper AIs that matter for timing: `npc_tirion_fordringAI` (`ScriptedAI`, `:1287`, intro and outro), `npc_shambling_horror_iccAI` (`:1782`), `npc_icc_ice_sphereAI` (`:2124`), `npc_raging_spiritAI` (`:2219`), `npc_valkyr_shadowguardAI` (`NullCreatureAI`, `:2411`), `npc_strangulate_vehicleAI` (`:2939`, Harvest Soul carrier), `npc_terenas_menethilAI` (`:3084`), `npc_spirit_wardenAI` (`:3289`), `npc_lk_spirit_bombAI` (`:3426`), `npc_lk_wicked_spiritAI` (`:3505`). BasicEvents: `StartMovementEvent` (`:498`), `VileSpiritActivateEvent` (`:521`), `TriggerWickedSpirit` (`:538`). Spell scripts: `spell_the_lich_king_quake` (`:1682`), `spell_the_lich_king_restore_soul` (`:3235`), `spell_the_lich_king_valkyr_target_search` (`:2691`), `spell_the_lich_king_vile_spirits_aura` (`:2792`). Normal-mode Frostmourne room spawn is in `instance_icecrown_citadel.cpp:2272-2290`.
`TheFrozenThrone/LichKingFrame.lua` / `.xml` are UI only: the movable "Val'kyr targets" frame (`CreateFrame` `:149`, `DestroyFrame` `:173`, `AddEntry` `:221`, `RemoveEntry` `:236`, dropdown menu); no timers or triggers.
**Scheduling:** `BossAI::events` `EventMap` with chrono literals (`15min`, `62s + 500ms`, `3500ms`), two-arg ranges (`30s, 31s`), and event groups `EVENT_GROUP_ABILITIES` / `EVENT_GROUP_BERSERK` / `EVENT_GROUP_VILE_SPIRITS` (`:284-290`) used with `CancelEventGroup` and `DelayEvents(52500ms, EVENT_GROUP_VILE_SPIRITS)` (`:1177`). One `events.Repeat(randtime(...))` (Pain and Suffering, `:1085`). Phases are a plain `uint8 _phase` member (`:642`, enum `:292-301`), not EventMap phases. Raw `uint16 _positionCheckTimer` (5000 ms fall check, `:655`, `:978-989`). BasicEvents via `m_Events.AddEventAtOffset` (`:862`, `:872`, `:1189`, `:1213`, `:830-831`). Helpers use their own `EventMap _events`; Ice Sphere and Spirit Bomb use raw `uint16 timer` (`:2129`, `:2178`, `:3452`). No `TaskScheduler`.

**Spells (player-relevant)**
| Enum | ID | Notes (difficulty variants if the script lists them, e.g. RAID_MODE(...)) |
|---|---|---|
| `SPELL_SUMMON_SHAMBLING_HORROR` | 70372 | P1. |
| `SPELL_SUMMON_DRUDGE_GHOULS` | 70358 | P1. |
| `SPELL_INFEST` | 70541 | Script comment "cast time 2 sec" (`:129`); aura removed above 90 % HP (`:1853-1856`). |
| `SPELL_NECROTIC_PLAGUE` / `_JUMP` | 70337 / 70338 | P1 only. |
| `SPELL_SHADOW_TRAP` | 73539 | `IsHeroic()` only (`:711-712`). |
| `SPELL_REMORSELESS_WINTER_1` / `_2` | 68981 / 72259 | Transition 1 / 2 (`:943`, `:954`). |
| `SPELL_PAIN_AND_SUFFERING` | 72133 | Transitions. |
| `SPELL_SUMMON_ICE_SPHERE` | 69104 | Transitions; sphere uses 69090 / 69091 / 69108. |
| `SPELL_RAGING_SPIRIT` | 69200 | Transitions. |
| `SPELL_SOUL_SHRIEK` | 69242 | Raging Spirit. |
| `SPELL_QUAKE` | 72262 | End of each transition. |
| `SPELL_DEFILE` | 72762 | Script comment "cast time 2 sec" (`:138`). |
| `SPELL_SOUL_REAPER` | 69409 | Script comment "instant" (`:141`). |
| `SPELL_SUMMON_VALKYR` / `_PERIODIC` | 69037 / 74361 | `Is25ManRaid() ? 74361 : 69037` (`:1145`). |
| `SPELL_LIFE_SIPHON` | 73488 | Heroic Val'kyr after 50 % (`:2466`, `:2606`). |
| `SPELL_VILE_SPIRITS` | 70498 | P3; on 10-man the aura script skips every 5th tick (`:2804`). |
| `SPELL_HARVEST_SOUL` | 68980 | P3 normal. |
| `SPELL_HARVEST_SOULS` | 73654 | P3 heroic. |
| `SPELL_RESTORE_SOULS` / `SPELL_RESTORE_SOUL` | 73650 / 72595 | Terenas: 73650 on heroic (`:3157`), 72595 normal (`:3112`). |
| `SPELL_SOUL_RIP` | 69397 | Spirit Warden (normal room). |
| `SPELL_DESTROY_SOUL` | 74086 | Normal room failure (`:3132`, `:3167`). |
| `SPELL_SHOCKWAVE` / `SPELL_ENRAGE` / `SPELL_FRENZY` | 72149 / 72143 / 28747 | Shambling Horror; Frenzy only `IsHeroic()` below 20 % (`:1801-1804`). |
| `SPELL_FURY_OF_FROSTMOURNE` | 72350 | 10 % outro (`:808`). |
| `SPELL_BERSERK2` | 47008 (`icecrown_citadel.h:48`) | 15 min (`:706`, `:1001`). |

**Events / timers**
| Event | Spell/action | First | Repeat | Condition (phase / difficulty / HP) | Source |
|---|---|---|---|---|---|
| Intro -> combat | `SAY_LK_INTRO_1` to `EVENT_INTRO_FINISH` | 3 + 11 + 9 + 31 + 1 = 55 after `SAY_LK_INTRO_1` | - | pre-fight | `boss_the_lich_king.cpp:1317`, `:1409`, `:1444`, `:1420`, `:1438` |
| `EVENT_BERSERK` | 47008 + `SAY_LK_BERSERK` | 900 | - | all; own group, never delayed (`:944`, `:956` are commented out) | `boss_the_lich_king.cpp:706` |
| `EVENT_SUMMON_SHAMBLING_HORROR` | 70372 (cast start) | 15 | 60 | P1 | `boss_the_lich_king.cpp:707`, `:1053` |
| `EVENT_SUMMON_DRUDGE_GHOUL` | 70358 | 10 | 30 | P1 | `boss_the_lich_king.cpp:708`, `:1057` |
| `EVENT_INFEST` | 70541 | 5 | 22.5 | P1 | `boss_the_lich_king.cpp:709`, `:1061` |
| `EVENT_NECROTIC_PLAGUE` | 70337 + `EMOTE_NECROTIC_PLAGUE_WARNING` | 30-31 | 30-31; 5 if no target | P1 | `boss_the_lich_king.cpp:710`, `:1068`, `:1071` |
| `EVENT_SHADOW_TRAP` | 73539 | 15.5 | 15.5 | P1, `IsHeroic()` | `boss_the_lich_king.cpp:712`, `:1076` |
| Horror `EVENT_ENRAGE` | 72143 | 11-14 (ticks only once engaged; forced engage 5 s after summon `:862`) | 20-25 | per add | `boss_the_lich_king.cpp:1796`, `:1826` |
| Horror `EVENT_SHOCKWAVE` | 72149 | 20-25 | 20-25 | per add | `boss_the_lich_king.cpp:1795`, `:1822` |
| Horror Frenzy | 28747 | HP < 20 % | - | `IsHeroic()` | `boss_the_lich_king.cpp:1801-1804` |
| `EVENT_QUAKE` / `EVENT_QUAKE_2` | 72262 + `SAY_LK_QUAKE` | 62.5 after Remorseless Winter cast | - | transitions | `boss_the_lich_king.cpp:945`, `:957` |
| `EVENT_PAIN_AND_SUFFERING` | 72133 | 3.5 | 1.25-1.75 heroic / 1.75-2.25 normal | transitions | `boss_the_lich_king.cpp:946`, `:958`, `:1085` |
| `EVENT_SUMMON_ICE_SPHERE` | 69104 | 8 | 7.5 | transitions | `boss_the_lich_king.cpp:947`, `:959`, `:1089` |
| `EVENT_SUMMON_RAGING_SPIRIT` | 69200 (cast start) | 4 | 20 if HP > 40 %, else 15 | transitions | `boss_the_lich_king.cpp:948`, `:960`, `:1094` |
| Spirit `EVENT_SOUL_SHRIEK` | 69242 | 12-15 after spawn | 12-15 | per add; skipped while passive (`:2315`) | `boss_the_lich_king.cpp:2230`, `:2317` |
| Spirit unroot | starts attacking | 3 | - | per add | `boss_the_lich_king.cpp:2229` |
| P2 `EVENT_INFEST` | 70541 | 14 after Quake | 22.5 | P2 | `boss_the_lich_king.cpp:1021`, `:1061` |
| P2 `EVENT_SUMMON_VALKYR` | 74361 (25) / 69037 (10) + `SAY_LK_SUMMON_VALKYR` | 20 after Quake | 45 | P2 | `boss_the_lich_king.cpp:1022`, `:1146` |
| P2 `EVENT_SOUL_REAPER` | 69409 | 40 after Quake | 30.5; 1 if tank not in melee | P2 | `boss_the_lich_king.cpp:1023`, `:1136`, `:1139` |
| P2 `EVENT_DEFILE` | 72762 + `EMOTE_DEFILE_WARNING` | 38 after Quake | 32.5; 1 if no target | P2 | `boss_the_lich_king.cpp:1024`, `:1123`, `:1128` |
| Defile vs Val'kyr sync | Val'kyr due in < 3.5 s: Defile moved to Val'kyr + 5 (25) / + 4 (10); Val'kyr due in 3.5-5 s: Val'kyr moved to 5 | - | - | P2 | `boss_the_lich_king.cpp:1101-1114` |
| Val'kyr pushes Defile | Defile due in < 5 (25) / 4 (10) after a Val'kyr cast: Defile rescheduled to that value | - | - | P2 | `boss_the_lich_king.cpp:1150-1152` |
| Val'kyr `EVENT_GRAB_PLAYER` | 69030 target search | 2.5 after spawn | 2 (retry), 0.5 after a failed charge | per add | `boss_the_lich_king.cpp:2419`, `:2568`, `:2505` |
| Val'kyr `EVENT_LIFE_SIPHON` | 73488 | 2 after reaching siphon point | 2.5 | heroic, after 50 % HP or drop | `boss_the_lich_king.cpp:2543`, `:2607` |
| P3 `EVENT_SOUL_REAPER` | 69409 | 40 after Quake 2 | 30.5 | P3 | `boss_the_lich_king.cpp:1036`, `:1136` |
| P3 `EVENT_DEFILE` | 72762 | 38 after Quake 2 | 32.5 | P3 | `boss_the_lich_king.cpp:1037`, `:1123` |
| P3 `EVENT_VILE_SPIRITS` | 70498 | 20 after Quake 2 | 30 | P3 (own group) | `boss_the_lich_king.cpp:1038`, `:1158` |
| Vile Spirit activation | spirits start chasing | 15 after each spirit spawns | - | P3 | `boss_the_lich_king.cpp:872` |
| P3 `EVENT_HARVEST_SOUL` | 68980 + `SAY_LK_HARVEST_SOUL` | 14 after Quake 2 | 75; 10 if no target | P3 normal | `boss_the_lich_king.cpp:1039`, `:1165`, `:1168` |
| Harvest Soul carrier | teleport victim to Frostmourne | 6.25 after the vehicle spawns | - | normal | `boss_the_lich_king.cpp:2968` |
| Normal room: Destroy Soul | 74086, room failed | 60 after Terenas spawns | - | normal | `boss_the_lich_king.cpp:3104` |
| Normal room: `EVENT_SOUL_RIP` | 69397 | 12-15 | 23-27 | normal | `boss_the_lich_king.cpp:3299`, `:3318` |
| P3 `EVENT_HARVEST_SOULS` | 73654 + `SAY_LK_HARVEST_SOUL` | 14 after Quake 2 | 100-110 (from the cast event) | P3 heroic | `boss_the_lich_king.cpp:1039`, `:1181` |
| `EVENT_FROSTMOURNE_HEROIC` | spawn Terenas (55 s lifetime), spirit bombs | Harvest Souls + 6 | - | heroic | `boss_the_lich_king.cpp:1180`, `:1206` |
| Terenas Restore Souls | 73650 cast start | Terenas spawn + 2 (= Harvest Souls + 8) | - | heroic | `boss_the_lich_king.cpp:3099`, `:3157` |
| Wicked spirit trigger | 73582, one spirit | 3 after room start | 3, 13 times | heroic room | `boss_the_lich_king.cpp:1213`, `:542`, `:552` |
| Spirit bomb | 73576 Explosion | 1 after landing | - | heroic room | `boss_the_lich_king.cpp:3452`, `:3463` |
| Vile Spirits during Frostmourne | existing timer delayed by 52.5; spirits already out re-activate after 55 | - | - | heroic | `boss_the_lich_king.cpp:1177`, `:1189` |
| `EVENT_START_ATTACK` (leave room) | back to P3 | Harvest Souls + 55 fallback; 1 after `ACTION_TELEPORT_BACK` | - | heroic | `boss_the_lich_king.cpp:1176`, `:752` |
| Post-room Defile | 72762 | 0 after `EVENT_START_ATTACK` | 32.5 | heroic | `boss_the_lich_king.cpp:1009` |
| Post-room Soul Reaper | 69409 | 7-12 after `EVENT_START_ATTACK` | 30.5 | heroic | `boss_the_lich_king.cpp:1010` |
| Outro | Tirion `ACTION_OUTRO` chain | fixed steps 2.6 / 30 / 39 / 50 / 65, then travel-time based | - | HP < 10 % | `boss_the_lich_king.cpp:1331-1338`, `:1509-1513` |

**Phase logic**
- `_phase` values: `PHASE_INTRO = 1`, `PHASE_ONE = 2`, `PHASE_TWO = 3`, `PHASE_THREE = 4`, `PHASE_TRANSITION = 5`, `PHASE_FROSTMOURNE = 6`, `PHASE_OUTRO = 7` (`:292-301`). Action ids: `ACTION_START_ATTACK = 1`, `ACTION_OUTRO = 2`, `ACTION_BREAK_FROSTMOURNE = 3`, `ACTION_TELEPORT_BACK = 4` (`:330-337`); `ACTION_RESTORE_LIGHT = -72262`, `ACTION_FROSTMOURNE_INTRO = -36823` (`icecrown_citadel.h:586-587`).
- Intro (Tirion gossip, `:1371-1381`): `SAY_LK_INTRO_1 = 0` when Tirion reaches his spot (`:1315`), `SAY_TIRION_INTRO_1 = 0` at +14 (`:1443`), `SAY_LK_INTRO_2 = 1` at +23 (`:1415`), `SAY_TIRION_INTRO_2 = 1` at +48 (`:1445`, `:1450`), `SAY_LK_INTRO_3 = 2` + Ice Lock at +54 (`:1436-1437`), combat at +55 (`:1438`, `:1462-1468`).
- Phase 1 (`JustEngagedWith`, `:700-712`): schedules at `:706-712`.
- Phase 1.5 at HP <= 70 % (`_phase == PHASE_ONE && !HealthAbovePct(70)` and not casting, `:772`): `events.CancelEventGroup(EVENT_GROUP_ABILITIES)` (`:777`), walk to centre. On arrival (`POINT_CENTER_1`, `:939-949`): `Talk(SAY_LK_REMORSELESS_WINTER = 4)` (`:941`), cast 68981, `EVENT_QUAKE` 62.5 s (`:945`), Pain and Suffering 3.5 s, Ice Sphere 8 s, Raging Spirit 4 s (`:946-948`). Walk time to centre is not in script.
- Phase 2 at `EVENT_QUAKE` (`:1018-1032`): `CancelEventGroup(EVENT_GROUP_ABILITIES)` (`:1020`), Infest 14 s, Val'kyr 20 s, Soul Reaper 40 s, Defile 38 s (`:1021-1024`), cast Quake, `Talk(SAY_LK_QUAKE = 5)` (`:1031`). Quake's script effect sends `ACTION_START_ATTACK` -> `EVENT_START_ATTACK` 5.25 s (`:1700`, `:740`).
- Phase 2.5 at HP <= 40 % (`:783-792`): same cancel (`:788`); on arrival (`POINT_CENTER_2`, `:950-961`): `Talk(SAY_LK_REMORSELESS_WINTER = 4)` (`:952`), cast 72259, despawn Val'kyrs (`:955`), `EVENT_QUAKE_2` 62.5 s (`:957`), same three transition events (`:958-960`). Raging Spirit repeat is 15 s here because HP <= 40 % (`:1094`).
- Phase 3 at `EVENT_QUAKE_2` (`:1033-1047`): `CancelEventGroup(EVENT_GROUP_ABILITIES)` (`:1035`), Soul Reaper 40 s, Defile 38 s, Vile Spirits 20 s (separate group), Harvest Soul (normal) or Harvest Souls (heroic) 14 s (`:1036-1039`), `Talk(SAY_LK_QUAKE = 5)` (`:1046`).
- Heroic Frostmourne room (`EVENT_HARVEST_SOULS`, `:1170-1203`): `Talk(SAY_LK_HARVEST_SOUL = 7)`, `_phase = PHASE_FROSTMOURNE`, `EVENT_START_ATTACK` 55 s fallback (`:1176`), `DelayEvents(52500ms, EVENT_GROUP_VILE_SPIRITS)` (`:1177`), `CancelEvent(EVENT_DEFILE)` and `CancelEvent(EVENT_SOUL_REAPER)` (`:1178-1179`), `EVENT_FROSTMOURNE_HEROIC` 6 s (`:1180`), next Harvest Souls 100-110 s (`:1181`). Terenas says `SAY_TERENAS_INTRO_1 = 0` and starts 73650 two seconds after spawning (`:3099`, `:3155-3157`), `SAY_TERENAS_INTRO_2 = 1` at 11 s (`:3100`, `:3160`). When Restore Souls resolves, its script sends `ACTION_TELEPORT_BACK` (`:3256`) -> `EVENT_START_ATTACK` in 1 s (`:752`) -> `_phase = PHASE_THREE`, Defile at 0 s, Soul Reaper 7-12 s (`:1005-1010`).
- Normal Harvest Soul: fight continues; `SAY_LK_FROSTMOURNE_ESCAPE = 8` on return (`:755-756`), `SAY_LK_FROSTMOURNE_KILL = 9` when a soul is lost (`:915-918`), both non-heroic only.
- Outro at HP < 10 % in phase 3 (`HealthBelowPct(10)`, `:794-814`): `events.Reset()` (`:801`), despawn all summons, cast Fury of Frostmourne 72350 (`:808`), Tirion `ACTION_OUTRO` (`:812`). Texts `SAY_LK_OUTRO_1..8 = 14..21` (`:1477`, `:1489`, `:1502`, `:1520`, `:1534`, `:1544`, `:1613`, `:1618`), `SAY_TIRION_OUTRO_1..3 = 2..4` (`:1622`, `:1576`, `:839`), `SAY_TERENAS_OUTRO_1/2 = 0/1` (`:1591`, `:1596`).
- Other texts: `SAY_LK_SUMMON_VALKYR = 6` (`:1144`), `SAY_LK_KILL = 10` (`:728`), `SAY_LK_BERSERK = 11` (`:1000`), `EMOTE_DEFILE_WARNING = 12` (`:1119`), `EMOTE_NECROTIC_PLAGUE_WARNING = 13` (`:1066`).
- In phases 1-3 no event executes while he is casting (`:994-995`); in transition / Frostmourne / outro the cast check is skipped (`PHASE_MASK_NO_CAST_CHECK`, `:303`).

## 4. First diff: DBM-Chromiecraft vs. AzerothCore

Method: for each ability, the DBM timer object and the value it is started with were compared with the first and repeat schedule in the script. A DBM value inside the AzerothCore range, or equal to its minimum for a cooldown timer, counts as a match. DBM references such as `:48` are lines of the module file named in the row. These tables were produced by reading the sources; I spot-checked 60 cited lines across five bosses and all matched. Phase 1 replaces them with a mechanical extract.

A mismatch is not automatically a wrong DBM value. Where DBM starts its bar from a different event than the script schedules from, the two numbers can both be right. Such rows say so in the verdict.

### 4.0 Overview

Rows are abilities. A row counts as MISMATCH if any part of it (first cast, repeat, one difficulty) is flagged, and as "DBM missing" if AzerothCore times the ability and DBM has no timer for it or for its first cast.

| # | Boss | match | MISMATCH | DBM missing | DBM only | n/a or not verifiable |
|---|---|---|---|---|---|---|
| 1 | Lord Marrowgar | 6 | 1 | 1 | 0 | 3 |
| 2 | Lady Deathwhisper | 4 | 3 | 3 | 0 | 4 |
| 3 | Icecrown Gunship Battle | 2 | 1 | 5 | 0 | 4 |
| 4 | Deathbringer Saurfang | 6 | 0 | 0 | 0 | 4 |
| 5 | Festergut | 8 | 1 | 1 | 0 | 2 |
| 6 | Rotface | 5 | 1 | 1 | 0 | 2 |
| 7 | Professor Putricide | 8 | 7 | 1 | 1 | 3 |
| 8 | Blood Prince Council | 5 | 4 | 2 | 0 | 2 |
| 9 | Blood-Queen Lana'thel | 5 | 2 | 2 | 0 | 5 |
| 10 | Valithria Dreamwalker | 3 | 4 | 4 | 0 | 3 |
| 11 | Sindragosa | 9 | 1 | 4 | 1 | 4 |
| 12 | The Lich King | 10 | 13 | 4 | 0 | 3 |
| | **Total** | 71 | 38 | 28 | 2 | 39 |

**Handlers that depend on boss unit IDs.** AzerothCore creates `boss1..n` only for the Gunship, the Blood Prince Council and Valithria (section 2.5). DBM-Core delivers a filtered unit event only for the registered unit (`DBM-Core.lua:815`).

| Module | Registration | Used for | On AzerothCore |
|---|---|---|---|
| `Deathwhisper.lua:25` | `UNIT_SPELLCAST_SUCCEEDED boss1` | Summon Spirit detection | dead, no `boss1` |
| `Deathbringer.lua:23` | `UNIT_HEALTH boss1` | "Frenzy soon" pre-warning | dead, no `boss1` |
| `Festergut.lua:20` | `UNIT_SPELLCAST_SUCCEEDED boss1` | Inhale Blight restart after Pungent Blight | dead, no `boss1` |
| `Putricide.lua:23`, `:256`, `:280` | `UNIT_HEALTH boss1`, `UNIT_TARGET boss1` | phase pre-warnings, end of transition | dead, no `boss1` |
| `Sindragosa.lua:19`, `:422` | `UNIT_HEALTH boss1`, `UNIT_TARGET boss1` | phase 3 pre-warning, landing detection | dead, no `boss1`; a scheduled fallback exists for landing |
| `GunshipBattle.lua:34` | `UNIT_SPELLCAST_SUCCEEDED boss1 boss2` | kill detection | frames exist, but are released before the final cast (see 4.3) |
| `BPCouncil.lua:30` | `UNIT_SPELLCAST_SUCCEEDED boss1 boss2 boss3` | Kinetic Bomb, Glittering Sparks | frames exist; spell name match is doubtful (see 4.8) |
| `Valithria.lua:21` | `UNIT_SPELLCAST_SUCCEEDED boss1` | portal cycle | frame exists; the cast comes from a trigger NPC (see 4.10) |
| `LichKing.lua:32`, `:36` | `UNIT_HEALTH target focus`, unfiltered `UNIT_SPELLCAST_SUCCEEDED` | phase pre-warnings | works, already rewritten upstream without `boss1` |

The fix is the same everywhere: register the events for `target`, `focus` and `mouseover` or unfiltered, and compare the creature ID, as the Lich King module already does.

**Yell and emote triggers.** All strings used in `CHAT_MSG_MONSTER_YELL` and emote handlers and in `RegisterKill` were compared with `creature_text` (base SQL plus all 2026 world updates):

- Present verbatim: Saurfang `PullAlliance`, `PullHorde`; Deathwhisper `YellReanimatedFanatic`; Gunship `PullAlliance`, `PullHorde`, `AddsAlliance`, `AddsHorde`, `MageAlliance`, `MageHorde`, `KillAlliance`, `KillHorde`; Putricide `YellTransform1`, `YellTransform2`, `YellHeroicTransition`; Rotface `YellSlimePipes1`, `YellSlimePipes2`; Council `FirstPull`; Sindragosa `YellAirphase`, `YellPhase2`; Valithria `YellPortals`; Lich King `LKPull`; trash `WarderTrap1-3`, `FleshreaperTrap1-3`.
- Present as pattern: Council `EmpoweredFlames` (`Empowered Flames speed toward $n!`), Lana'thel `SwarmingShadows` (`Shadows amass and swarm around $n!`).
- **Not matching:** trash `SindragosaEvent`. DBM expects "You must not approach the Frost Queen. Quickly, stop them!", the database has "You must not approach the Frost Queen! Quickly, stop them!" (npc 37503).
- The Gunship `MageAlliance` string contains a hyphen ("battle-mage") and is tested with `msg:find(L.MageAlliance)` without the plain flag (`GunshipBattle.lua:133`). In a Lua pattern the hyphen is a quantifier, so only the exact-equality fallback on the same line can match.

**Mismatches at a glance**

Every row flagged MISMATCH or DBM missing, copied from the per-boss tables below.

| # | Boss | Ability | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| 1 | Lord Marrowgar | Berserk | 600 (`:131`) | — | match (600); MISMATCH only if the realm name is literally "Lordaeron" or "Frostmourne" (DBM would show 360) |
| 1 | Lord Marrowgar | Coldflame | 5 (`:129`) | 5 (`:207`) | DBM missing (5 s cadence, low value) |
| 2 | Lady Deathwhisper | Berserk | 600 (`:284`) | — | match (600); MISMATCH only if the realm name is literally "Lordaeron" or "Frostmourne" (420) |
| 2 | Lady Deathwhisper | Adds, phase 1 | 5 (`:289`) | 60 normal / 45 heroic (`:419`) | first: MISMATCH (minor, DBM 5.5 vs AC 5.0); repeat: match |
| 2 | Lady Deathwhisper | Death and Decay | 10 (`:285`) | 22-30 (`:372`) | DBM missing (no CD timer) |
| 2 | Lady Deathwhisper | Dark Transformation / Empowerment / Martyrdom | 20-30 (`:290`) | 18-25 (`:423`), one random cultist per tick | DBM missing (no timer; announces exist) |
| 2 | Lady Deathwhisper | Frostbolt (interruptible) | 10-12 after phase 2 (`:320`) | 12 (`:427`) | DBM missing (CD timer) |
| 2 | Lady Deathwhisper | Vengeful Shade summon | 12-15 (`:323`) | 12 (`:455`) | MISMATCH (DBM 11 is below AC first minimum 12 and below AC repeat 12) |
| 3 | Icecrown Gunship Battle | Below Zero (first) | no fixed time: enemy ship below 90% health and at least 45 s after enemy captain creation, plus mage run-in (`:576-581`, `:785,850-854`) | — | MISMATCH (DBM fixed 37/39 s from pull; AC is HP-gated) |
| 3 | Icecrown Gunship Battle | Sergeant Bladestorm | 13-18 (`:1696`) | 25-30 (`:1724`) | DBM missing (timer; announce exists) |
| 3 | Icecrown Gunship Battle | Sergeant Wounding Strike | 5-10 (`:1697`) | 7-13 (`:1728`) | DBM missing (timer; announce exists) |
| 3 | Icecrown Gunship Battle | Add rank-ups | 100 after add is in place (`:406`) | +70, +60, heroic +90 → 72525 (`:390,405-406`) | DBM missing (no timers; no handler at all for 72525) |
| 3 | Icecrown Gunship Battle | Rocket Artillery | on reaching slot | 9 per rocketeer (`:1967`) | DBM missing |
| 3 | Icecrown Gunship Battle | Rifleman / mortar respawn | 13 (`:859-860`) | 30 s slot cooldown, 1.5 s poll | DBM missing (low value) |
| 5 | Festergut | Vile Gas | 30-40 | 28-35 (>= 20 after a Gas Spore) | DBM missing |
| 5 | Festergut | Stinky Decimate (`Trash.lua`) | 20-25 | 20-25 | MISMATCH — DBM 33 is above the AC max of 25; the 28 s pre-warning is cancelled by the next cast (`Trash.lua:98`) before it can show |
| 6 | Rotface | Mutated Infection | 14 | 14 on 10-man; 14/12/10/8/6 stepping every 90 s on 25-man | DBM missing |
| 6 | Rotface | Precious Decimate (`Trash.lua`) | 20-25 | 20-25 | MISMATCH — DBM 33 is above the AC max of 25 |
| 7 | Professor Putricide | Slime Puddle across a transition | - | 35 + 24 = 59 normal; 35 + 49 = 84 heroic, same for 10H and 25H (`:552`, `:681`) | normal match; heroic `MISMATCH` (25H 75 vs 84; 10H 85 vs 84) |
| 7 | Professor Putricide | Unstable Experiment after 80 % | no fresh schedule; the pending event is only pushed by +24 (normal) / +49 (heroic) (`:681`) | 35-40 | `MISMATCH` (DBM fixed 30 s after the drink; AC = time left on the old timer + 24 / 49) |
| 7 | Professor Putricide | Unbound Plague across a transition | - | 90 + 49 = 139; two transitions inside one cooldown 90 + 98 = 188 (`:625`, `:681`) | `MISMATCH` (130 vs 139; 170 vs 188) |
| 7 | Professor Putricide | Malleable Goo | 25-28 (normal) / 50-53 (heroic) after `ChangePhase()` (`:725`) | 25-30 (`:651`) | repeat match; first `MISMATCH` (different anchor: DBM 15 s after drink cast start + 4 / 30; AC counts from transition start, see Uncertain) |
| 7 | Professor Putricide | Malleable Goo across 35 % | - | 25-30 + 24 = 49-54 normal; + 49 = 74-79 heroic | `MISMATCH` (DBM below AC minimum in all difficulties) |
| 7 | Professor Putricide | Choking Gas Bomb | 35-40 (normal) / 60-65 (heroic) after `ChangePhase()` (`:726`) | 35-40 (`:656`) | repeat match; first `MISMATCH` (same anchor problem as Goo) |
| 7 | Professor Putricide | Choking Gas Bomb across 35 % | - | 35-40 + 24 = 59-64 normal; + 49 = 84-89 heroic | normal match (minimum); 10H match; 25H `MISMATCH` (75 vs 84-89) |
| 7 | Professor Putricide | Mutated Plague | 10 after `ChangePhase()` 2→3 (`:731`), effectively the first 10 s tick after re-engage | 10 (`:661`) | repeat match; first `DBM missing` |
| 8 | Blood Prince Council | Invocation of Blood (target switch) | 45 (`:842`) | 46 (`:1035`), plus the visual's travel time before the aura lands | first match; repeat `MISMATCH` (minor: default 46.5 vs 46; restarted from the aura each time so no drift) |
| 8 | Blood Prince Council | Conjure Flame (not empowered) | 20 (`:546`) | 20-25 (`:710`) | `MISMATCH` (15.3 is below the AC minimum 20) and first `DBM missing` |
| 8 | Blood Prince Council | Conjure Empowered Flame | - | 15 (`:705`) | `MISMATCH` (minor: 15.3 vs 15) |
| 8 | Blood Prince Council | Glittering Sparks | 12-15 (`:545`) | 15-25 (`:699`) | repeat match; first `DBM missing` |
| 8 | Blood Prince Council | First-pull RP | princes stand up and become attackable 14 after `SAY_INTRO_1` (`:1135`, `:1163-1180`) | - | `MISMATCH` (29 vs 14, assuming `L.FirstPull` is `SAY_INTRO_1`) |
| 8 | Blood Prince Council | Shock Vortex explosion delay | 4.5 after the vortex is summoned (`:911`) | - | `DBM missing` (minor) |
| 9 | Blood-Queen Lana'thel | Swarming Shadows | 30 (`:220`) | 30 (`:474`); DBM restarts 30.5 from the emote `:236` | `MISMATCH` (minor: 30.5 vs 30) |
| 9 | Blood-Queen Lana'thel | Swarming Shadows after air phase | 20 after landing (`:321`) = at least 29.5 s plus the two flight legs after Incite Terror | 30 | `MISMATCH` (DBM too early; estimated AC ~39 s, see Uncertain) |
| 9 | Blood-Queen Lana'thel | Twilight Bloodbolt | 15-25 (`:221`) | 10-15 (`:493`) | repeat match; first `DBM missing` |
| 9 | Blood-Queen Lana'thel | Delirious Slash | 10-12 (`:218`) | 20-24 (`:427`) | `DBM missing` |
| 10 | Valithria Dreamwalker | Portals | 45-48 (`:320`) | 45-48 (`:446`) | `match` for the first bar (AC minimum). Repeat is `MISMATCH`/dead: restart happens only in `Portals()` (`Valithria.lua:135`), called from `UNIT_SPELLCAST_SUCCEEDED boss1` when the spell NAME equals that of 71305/71987 (`Valithria.lua:59-60`, `:224-228`). In AC, Valithria casts 72224 at the event; 71305/71987 are cast 15 s later by the pre-effect trigger NPC (`:405`, `:410`, `:180`). See Missing/dead. |
| 10 | Valithria Dreamwalker | Gluttonous Abomination wave | 5 + aura period (`:594`; period not in script) | period, period, then -3 s per wave, floor 5 (`:1203`, `:1220`) | `MISMATCH`: DBM shrinks 5 s per wave after a 55/55/55 plateau, AC shrinks 3 s per wave from the third interval. DBM's "22 then 60" shape cannot come out of the AC formula for any single amplitude (first interval = full amplitude). |
| 10 | Valithria Dreamwalker | Blazing Skeleton wave | 30 + aura period (`:598`; period not in script) | period, period, then -5 s per wave, floor 5 (`:1200`, `:1220`) | `MISMATCH` (shape): same 5 s step and 5 s floor, but AC repeats the full interval twice before decaying and DBM's first value (53) is not "30 + 60". Needs the DBC amplitude. |
| 10 | Valithria Dreamwalker | Suppresser wave | 10 + aura period (`:595`; period not in script) | period, period, then -2 s per wave, floor 5 (`:1206`, `:1220`) | `MISMATCH`: DBM goes flat at 50 after wave 4, AC keeps shrinking 2 s per wave. |
| 10 | Valithria Dreamwalker | Blistering Zombie wave | 15 + aura period (`:596`) | -1 s per wave, floor 5 (`:1209`) | `DBM missing` |
| 10 | Valithria Dreamwalker | Risen Archmage wave | 20 + aura period (`:597`) | -1 s per wave, floor 5 (`:1209`) | `DBM missing` |
| 10 | Valithria Dreamwalker | Lay Waste | 15-20 after skeleton engages (`:880`) | 15-20 (`:902`) | `n/a` for duration (aura length not in script); `DBM missing` for a next-cast timer. |
| 10 | Valithria Dreamwalker | Column of Frost | 10-20 (`:679`) | 15-25 (`:746`) | `DBM missing` |
| 11 | Sindragosa | Frost Breath | 8-12 (`:331`); 7-10 after landing (`:631`) | 20-25 (`:535`) | repeat `match`; first cast and post-landing cast: `DBM missing`. |
| 11 | Sindragosa | Icy Grip / Blistering Cold (first) | 33.5 fixed (`:333`) | - | `MISMATCH`: DBM 1.9 s below the AC fixed value. |
| 11 | Sindragosa | Frost Bomb | arrival + 7 (`:426`) | 6, 4 bombs (`:622`, `:619`); explosion 5.5 s after spawn (`:479`) | `DBM missing` |
| 11 | Sindragosa | Cleave | 10 (`:329`); 13-15 after landing (`:629`) | 10-15 (`:517`) | `DBM missing` (tank-only). |
| 11 | Sindragosa | Ice Tomb asphyxiation | 22.5 after tomb spawn (`:693`) | - | `DBM missing` |
| 12 | The Lich King | Shambling Horror | cast start 15 (`:707`) | 60 (`:1053`) | repeat `match`; first is `MISMATCH` unless 70372 has a 5 s cast (cast time not in script; DBM counts to the summon). |
| 12 | The Lich King | Infest (P1) | 5 (`:709`) | 22.5 fixed (`:1061`) | first `match`; repeat `MISMATCH`: DBM 21.2 vs AC fixed 22.5 (1.3 s short). |
| 12 | The Lich King | Infest (P2) | 14 after Quake (`:1021`) | 22.5 | `MISMATCH`: DBM 1.8 s early. |
| 12 | The Lich King | Horror Enrage | 11-14 after the horror engages; engage is forced 5 s after summon (`:1796`, `:862`; events only tick when engaged, `CreatureAI.cpp:350-353`) -> about 16-19 after summon | 20-25 (`:1826`) | repeat `match` (20 = AC minimum, 25 = AC maximum); first is `MISMATCH` (DBM about 4-7 s early) unless the horror is put in combat before the 5 s mark. |
| 12 | The Lich King | Raging Spirit | cast start at 4 in both transitions (`:948`, `:960`) + cast time (not in script) | 20 if HP > 40 %, else 15 (`:1094`) | repeat `match`; first `MISMATCH`: AC uses the same 4 s in both transitions, so DBM's 6 and 5 cannot both be right. |
| 12 | The Lich King | Soul Shriek | 12-15 after the spirit spawns (`:2230`) | 12-15 (`:2317`) | repeat `match`; first `MISMATCH` (DBM 18-20 vs AC 12-15). |
| 12 | The Lich King | Ice Spheres | 8 (`:947`, `:959`) | 7.5 (`:1089`) | `DBM missing` (timer). |
| 12 | The Lich King | Pain and Suffering | 3.5 (`:946`) | 1.25-1.75 H / 1.75-2.25 N (`:1085`) | `DBM missing` |
| 12 | The Lich King | Val'kyr | 20 after Quake (`:1022`) | 45 (`:1146`); can be pushed to +5 by Defile (`:1114`) | `MISMATCH` first (DBM 3 s early); repeat 45.2 vs 45 is 0.2 s over (close). |
| 12 | The Lich King | Defile (P2) | 38 (`:1024`) | 32.5 (`:1123`) | `MISMATCH` (minor): first 0.5 s early, repeat 0.5 s under the AC fixed value. The P3 line already carries `-- AC: 38s`; this one does not. |
| 12 | The Lich King | Soul Reaper (P3) | 40 after Quake 2 (`:1036`) | 30.5 | `MISMATCH`: DBM 2.5 s early. |
| 12 | The Lich King | Vile Spirits | 20 after Quake 2 (`:1038`) | 30 (`:1158`) | `MISMATCH`: first 3 s early; repeat 0.5 s over. |
| 12 | The Lich King | Harvest Soul (normal) | cast start 14 (`:1039`) + cast time (not in script) | 75 (`:1165`) | repeat `match`; first `MISMATCH` (DBM at least 0.4 s early). |
| 12 | The Lich King | Post-room Soul Reaper | 1 + 7-12 = 8-13 after teleport back (`:752`, `:1010`) | 30.5 | `MISMATCH`: DBM 4.5-9.5 s early. |
| 12 | The Lich King | Post-room Vile Spirits | pre-room remaining time + 52.5 (`:1177`); with first Harvest at Quake + 14 and Vile at Quake + 20 that is Harvest + 58.5 | 30 | `MISMATCH` (derived): if the room lasts 48 s (8 + 40 s cast, cast time not in script) AC gives about 10.5 s after leaving vs DBM 7.81. |
| 12 | The Lich King | Horror Shockwave | 20-25 (`:1795`) | 20-25 (`:1822`) | `DBM missing` |
| 12 | The Lich King | Normal room deadline | Destroy Soul 60 after Terenas spawns (`:3104`) | - | `DBM missing` |

### 4.1 Lord Marrowgar (npc 36612)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Bone Spike Graveyard | `timerBoneSpike`, `NewCDTimer(15, 69057, ..., keep)` @ `LordMarrowgar.lua:29` | `Start(10-delay)` @ `:48` (carries `-- AC: 10-15s`); repeat `Start()` = 15 on `SPELL_CAST_START` @ `:92` | 10-15 (`:128`) | 15-20 (`:201`) | match (DBM = AC minimum for both) |
| Bone Spike after Bone Storm (normal) | same timer, `Start(15)` on `SPELL_AURA_REMOVED 69076` @ `:84`; `Cancel()` on aura applied @ `:70` | 15 | 15-20 after storm end, normal only (`:269`) | — | match (minimum) |
| Bone Storm CD | `timerWhirlwindCD`, `NewCDTimer(90, 69076)` @ `:30` | `Start(45-delay)` @ `:47`; repeat `Start()` = 90 on `SPELL_CAST_START 69076` @ `:97` | 45-50 (`:130`) | 90-95 from cast start (`:221`) | match (minimum) |
| Bone Storm pre-warning | `preWarnWhirlwind`, `NewSoonAnnounce(69076)` @ `:22` | `Schedule(40-delay)` @ `:46`; `Schedule(85)` @ `:96` | 45-50 | 90-95 | match (5 s before AC minimum) |
| Bone Storm duration | `timerWhirlwind`, `NewBuffActiveTimer(20, 69076)` @ `:31` | `Show(30)` on 25-man @ `:65` (carries `-- AC: 30s on 25-man, 20s on 10-man`), default 20 @ `:67` | 20 / 30 via `RAID_MODE` (`:226`) | — | match |
| Bone Storm cast | `timerWhirlwindStart`, `NewCastTimer(69076)` @ `:34` | `Start()` @ `:98` (duration from client spell data) | 3.05 s warn-to-begin (`:222`); cast time itself not in script | — | n/a |
| Bone Spike cast | `timerBoneSpikeUp`, `NewCastTimer(69057)` @ `:33` | `Start()` @ `:93` | cast time not in script | — | n/a |
| Boned achievement | `timerBoned`, `NewAchievementTimer(8, 4610)` @ `:32` | `Restart()` on `SPELL_SUMMON` @ `:114` | 8 (`:452`) | — | match |
| Berserk | `berserkTimer`, `NewBerserkTimer(realm == "Lordaeron"/"Frostmourne" and 360 or 600)` @ `:39` | `Start(-delay)` @ `:49` | 600 (`:131`) | — | match (600); MISMATCH only if the realm name is literally "Lordaeron" or "Frostmourne" (DBM would show 360) |
| Coldflame | none (only `specWarnColdflame` GTFO @ `:26`, damage-driven @ `:104`) | — | 5 (`:129`) | 5 (`:207`) | DBM missing (5 s cadence, low value) |
| Bone Slice | none | — | 10 (`:127`) | 10 after each storm (`:267`) | n/a (tank melee replacement) |

**Missing or dead warnings**
- `SPELL_CAST_START` IDs 73144 and 73145 ("during bone storm HC", `LordMarrowgar.lua:16,90`) are never cast by the script: the in-storm heroic spike is the same `SPELL_BONE_SPIKE_GRAVEYARD` 69057 cast with the triggered flag (`boss_lord_marrowgar.cpp:200`). Dead IDs on AC.
- Because that in-storm heroic cast is triggered, it may not produce `SPELL_CAST_START` at all (core behaviour, not in the local sources). If it does not, `warnBoneSpike` and the `timerBoneSpike` restart (`LordMarrowgar.lua:91-92`) never fire during Bone Storm on heroic and the bar started before the storm runs out with no refresh; `warnImpale` via `SPELL_SUMMON` (`:112-113`) would still fire because the summon is cast by the player (`boss_lord_marrowgar.cpp:580`).
- `specWarnColdflame` listens for periodic damage 69146/70823/70824/70825 (`LordMarrowgar.lua:51-52,104`); the script only names 69140/72705/69145/69147, so the damage IDs cannot be confirmed here.
- No yell-based triggers in this module.
- No DBM announce for Coldflame casts or for the berserk cast itself (timer only).

**Uncertain**
- Whether a triggered creature cast emits `SPELL_CAST_START` (Spell.cpp not in the local checkout).
- Cast times of 69076 and 69057, and difficulty spell IDs for 69057/69076/69140 (DBC, not in script).
- The casting check at `boss_lord_marrowgar.cpp:186-187` can delay any event by up to one cast time; real intervals can exceed the listed maxima.

### 4.2 Lady Deathwhisper (npc 36855)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Berserk | `berserkTimer`, `NewBerserkTimer(realm == "Lordaeron"/"Frostmourne" and 420 or 600)` @ `Deathwhisper.lua:35` | `Start(-delay)` @ `:324` | 600 (`:284`) | — | match (600); MISMATCH only if the realm name is literally "Lordaeron" or "Frostmourne" (420) |
| Adds, phase 1 | `timerAdds`, `NewTimer(60, "TimerAdds")` @ `:50`; loop `addsTimer` @ `:265-277` (45 heroic / 60 normal) | `Start(5.5-delay)` @ `:325`, pre-warn 2.5 @ `:326` | 5 (`:289`) | 60 normal / 45 heroic (`:419`) | first: MISMATCH (minor, DBM 5.5 vs AC 5.0); repeat: match |
| Adds, phase 2 | same timer; `Cancel()` @ `:453`, heroic `Start(45)` @ `:458` + loop @ `:460` | 45 (heroic only) | 45, heroic only (`:328`) | 45 (`:439`) | match |
| Dominate Mind CD | `timerDominateMindCD`, `NewCDTimer(40, 71289, ..., keep)` @ `:61` | `Start(30-delay)` if not 10N @ `:329` (carries `-- AC: 30s`); repeat `Start()` = 40 on `SPELL_CAST_SUCCESS 71289` @ `:380` | 30, not 10N (`:286-287`) | 40-45 (`:409`) | match (minimum) |
| Dominate Mind duration | `timerDominateMind`, `NewBuffActiveTimer(12, 71289)` @ `:60` | `Start()` @ `:246` | not in script (aura duration) | — | n/a |
| Death and Decay | none (only `specWarnDeathDecay` GTFO @ `:58`, aura-driven @ `:420-424`) | — | 10 (`:285`) | 22-30 (`:372`) | DBM missing (no CD timer) |
| Dark Transformation / Empowerment / Martyrdom | `warnDarkTransformation` @ `:44`, `warnDarkEmpowerment` @ `:45`, `specWarnDarkMartyrdom` @ `:48`; no timer | — | 20-30 (`:290`) | 18-25 (`:423`), one random cultist per tick | DBM missing (no timer; announces exist) |
| Frostbolt (interruptible) | `specWarnFrostbolt` @ `:79`, `timerFrostboltCast` `NewCastTimer(2, 72007)` @ `:85`; no CD timer | — | 10-12 after phase 2 (`:320`) | 12 (`:427`) | DBM missing (CD timer) |
| Frostbolt Volley | `timerFrostboltVolleyCD`, `NewVarTimer("v13-16", 72905)` @ `:86` | `Start("v19-21")` at phase 2 @ `:454`; repeat `Start()` on `SPELL_CAST_SUCCESS` @ `:399-400` | 19-21 (`:321`) | 13-15 (`:431`) | first: match; repeat: match on minimum, DBM max 16 is 1 s above AC max 15 |
| Touch of Insignificance CD | `timerTouchInsignificanceCD`, `NewVarTimer("v6-9", 71204, ..., keep)` @ `:88` (carries `-- AC: 6-9s.`) | `Start("v6-9")` at phase 2 @ `:452`; repeat @ `:402` | 6-9 (`:322`) | 6-9 (`:435`) | match |
| Touch of Insignificance debuff | `timerTouchInsignificance`, `NewTargetTimer(30, 71204)` @ `:87` | on aura @ `:432` | not in script | — | n/a |
| Vengeful Shade summon | `timerSummonSpiritCD`, `NewCDTimer(11, 71426, ..., keep)` @ `:84` | `Start()` = 11 at phase 2 @ `:451`; repeat `Start()` = 11 on `UNIT_SPELLCAST_SUCCEEDED boss1` @ `:527-530` | 12-15 (`:323`) | 12 (`:455`) | MISMATCH (DBM 11 is below AC first minimum 12 and below AC repeat 12) |
| Shadow Bolt | none | — | 2 (`:288`) | 2.1 (`:415`) | n/a (filler) |
| Add abilities (Vampiric Might, Curse of Torpor, etc.) | `specWarnVampricMight` @ `:47`, `specWarnCurseTorpor` @ `:77`; no timers | — | see events table | see events table | n/a (per-add, announces exist) |

**Missing or dead warnings**
- Summon Spirit is the main "never fires" candidate: DBM detects it only through `UNIT_SPELLCAST_SUCCEEDED boss1` with `spellName == GetSpellInfo(71426)` (`Deathwhisper.lua:25,95,526-527`). AC casts `SPELL_SUMMON_SHADE` 71363 as a triggered spell (`boss_lady_deathwhisper.cpp:69,453`). It fires only if (a) the client has a `boss1` unit for her, and the script itself never sends an encounter-frame engage (no `SendEncounterUnit` in this file; BossAI base not in the local checkout), and (b) 71363 has the same localized name as 71426 (DBC, not in script). If either fails, `warnSummonSpirit`, the `timerSummonSpiritCD` refresh and the experimental `specWarnVengefulShadeOnYou` (`:515-524`) are dead and only the first 11 s bar from the phase switch shows. The combat-log alternative `SPELL_SUMMON 71426` is commented out (`:22,485-492`).
- `CHAT_MSG_MONSTER_YELL` → `warnReanimating` (`Deathwhisper.lua:501-504`) is keyed on `L.YellReanimatedFanatic = "Arise, and exult in your pure form!"` (`localization.en.lua:56`). The matching AC text group is `SAY_ANIMATE_DEAD` (13), spoken by the boss at the moment the add revives, 6 s after the martyrdom lands (`boss_lady_deathwhisper.cpp:757-758,879-880`), so the warning arrives when the add is already up. TODO verify against creature_text (group 13 text, and that it is a yell rather than a say).
- In AC, Dark Martyrdom is driven by the boss's `EVENT_EMPOWER_CULTIST` roll (`:640-641`), phase 1 only, and nothing else triggers it in the script; `specWarnDarkMartyrdom` (`Deathwhisper.lua:370-372`) therefore can only fire in phase 1 at the 18-25 s empower cadence.
- No DBM timer or announce for Death and Decay casts (only the standing-in-it GTFO), for the Frostbolt cooldown, or for the Empower Cultist cadence.
- `timerAdds` runs on a self-rescheduling loop (`Deathwhisper.lua:265-277`) rather than on a server signal; AC delays `EVENT_SUMMON_WAVE_P1` while she is casting (`boss_lady_deathwhisper.cpp:340-341`), so the bar can drift early over several waves.
- Darnavan (weekly quest add, `:576-579`) has no DBM coverage (Bladestorm 65947, Intimidating Shout 65930).

**Uncertain**
- Whether Lady Deathwhisper gets a `boss1` unit on AC (engage frame is not sent from this script).
- Spell name of 71363 versus 71426, and whether the triggered 71363 cast produces `UNIT_SPELLCAST_SUCCEEDED` (client/DBC).
- Difficulty IDs DBM listens for that the script does not list: Frostbolt 72007/72501/72502, Frostbolt Volley 72906-72908, Death and Decay 72108-72110 (DBC spell-difficulty mapping, not in script).
- Aura durations for Dominate Mind (DBM 12) and Touch of Insignificance (DBM 30): not in script.
- How much the Shadow Bolt cast (2.1 s cadence, cast time not in script) delays other phase 1 events through the casting check at `:340-341`.

### 4.3 Icecrown Gunship Battle (npc 36939 High Overlord Saurfang / 36948 Muradin Bronzebeard; ships 37215 Orgrim's Hammer / 37540 The Skybreaker)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Boarding adds | `timerAdds`, `NewTimer(60, "TimerAdds")` @ `GunshipBattle.lua:49`; `warnAddsSoon` @ `:44` | `Start(12-delay)` @ `:68`, pre-warn `Schedule(7-delay)` @ `:69`; repeat `Start()` = 60 + pre-warn 55 from the adds yell @ `:57-61,130-132` | 12 after combat start (`:858` / `:1194`) | 60 (`:1016` / `:1355`) | match |
| Below Zero (first) | `timerBelowZeroCD`, `NewNextTimer(35, 69705)` @ `:47` | `Start(39-delay)` Alliance @ `:73`, `Start(37-delay)` Horde @ `:75` (commented "Approximate ... Corrected on yell later") | no fixed time: enemy ship below 90% health and at least 45 s after enemy captain creation, plus mage run-in (`:576-581`, `:785,850-854`) | — | MISMATCH (DBM fixed 37/39 s from pull; AC is HP-gated) |
| Below Zero (yell correction) | `timerBelowZeroCD:Update(...)` on mage yell @ `:133-146` | first: `Update(34, 39)` Alliance / `Update(34.5, 37)` Horde; later: `Update(30, 35)` / `Update(32.5, 35)`, i.e. 5 s (A) / 2.5 s (H) remaining after the yell | yell and mage spawn are the same event (`:990-991` / `:1329-1330`); cast starts when the mage reaches its slot (`:1812-1818`); run-in time not in script | — | n/a (cannot confirm 5 / 2.5 s; see Uncertain for distances) |
| Below Zero (repeat) | same timer, `Start()` = 35 on `SPELL_AURA_REMOVED 69705` @ `:108-110` | — | — | 30-33.5 after freeze mage death to the next yell/spawn (`:895` / `:1231`), plus run-in and cast time | match (approximate: 35 = AC 30-33.5 plus an unscripted run-in; not an exact "next") |
| Combat start (RP) | `timerCombatStart`, `NewCombatTimer(47.5)` @ `:46` | `Start()` = 47.5 on `L.PullAlliance` @ `:126-127`; `Start(45)` on `L.PullHorde` @ `:128-129` | not in script: enemy ship is created 23 s (Alliance, `:1133,1135`) / 19.6 s (Horde, `:798,800`) after the first intro text, then flies until transport event 22860 | — | n/a (flight time lives in transport data) |
| Battle Fury | `timerBattleFuryActive`, `NewBuffActiveTimer(17, 69638)` @ `:48`; `warnBattleFury` @ `:41` | on aura 72306/69638 on the enemy captain @ `:91-92,99-104` | script only casts 69637 on engage (`:809-810` / `:1145-1146`) | not in script | n/a |
| Sergeant Bladestorm | `warnBladestorm` @ `:42`, no timer | — | 13-18 (`:1696`) | 25-30 (`:1724`) | DBM missing (timer; announce exists) |
| Sergeant Wounding Strike | `warnWoundingStrike` @ `:43`, no timer | — | 5-10 (`:1697`) | 7-13 (`:1728`) | DBM missing (timer; announce exists) |
| Add rank-ups | `warnExperienced` / `warnVeteran` / `warnElite` @ `:38-40` (default off), no timers | — | 100 after add is in place (`:406`) | +70, +60, heroic +90 → 72525 (`:390,405-406`) | DBM missing (no timers; no handler at all for 72525) |
| Rocket Artillery | none | — | on reaching slot | 9 per rocketeer (`:1967`) | DBM missing |
| Rifleman / mortar respawn | none | — | 13 (`:859-860`) | 30 s slot cooldown, 1.5 s poll | DBM missing (low value) |
| Captain Cleave | none | — | 3-6 (`:812`) | 4-8 (`:1047`) | n/a (tank only) |

**Missing or dead warnings**
- Yell triggers and the AC text groups they should map to (all TODO verify against creature_text):
  - `L.PullAlliance = "Fire up the engines! We got a meetin' with destiny, lads!"` (`localization.en.lua:88`) → `SAY_MURADIN_INTRO_1` (0), gossip + 5 s (`:1133,1291`).
  - `L.PullHorde = "Rise up, sons and daughters of the Horde! Today we battle a hated enemy of the Horde! LOK'TAR OGAR!"` (`:89`) → `SAY_SAURFANG_INTRO_1` (0), gossip + 5 s (`:798,955`).
  - `L.AddsAlliance = "Reavers, Sergeants, attack"` (`:92`) → `SAY_SAURFANG_ENTER_SKYBREAKER` (8) (`:994`).
  - `L.AddsHorde = "Marines, Sergeants, attack"` (`:93`) → `SAY_MURADIN_ENTER_ORGRIMMS_HAMMER` (9) (`:1333`).
  - `L.MageAlliance = "We're taking hull damage, get a battle-mage out here to shut down those cannons!"` (`:94`) → `SAY_SAURFANG_MAGES` (11) (`:990`).
  - `L.MageHorde = "We're taking hull damage, get a sorcerer out here to shut down those cannons!"` (`:95`) → `SAY_MURADIN_SORCERERS` (12) (`:1329`).
  - `L.KillAlliance = "Don't say I didn't warn ya, scoundrels! Onward, brothers and sisters!"` (`:96`, `RegisterKill` @ `GunshipBattle.lua:11`) → `SAY_MURADIN_VICTORY` (13) (`:638,645`).
  - `L.KillHorde = "The Alliance falter. Onward to the Lich King!"` (`:97`, `RegisterKill` @ `GunshipBattle.lua:17`) → `SAY_SAURFANG_VICTORY` (12) (`:642,645`).
- `L.MageAlliance` contains a hyphen ("battle-mage"). `msg:find(L.MageAlliance)` (`GunshipBattle.lua:133`) treats `e-` as a Lua pattern quantifier and cannot match the literal text, so the Alliance branch relies entirely on the `msg == L.MageAlliance` fallback. Any difference in the DB text (punctuation, spacing) silently disables the Below Zero correction for Alliance raids.
- The adds timer after the first wave is purely yell-driven (`Adds(self)` @ `GunshipBattle.lua:130-132`; the timed loop is commented out @ `:62-63,70`). If the adds text does not match, only the initial 12 s bar ever shows.
- Kill detection via `UNIT_SPELLCAST_SUCCEEDED boss1 boss2` + `GetSpellInfo(72340)` (`GunshipBattle.lua:34,119-122`): AC sends `ENCOUNTER_FRAME_DISENGAGE` for both ships (`:594-600`) before the friendly ship casts 72340 (`:655-657`), so the boss units may already be gone when the cast happens. The victory yell is then the only kill trigger.
- `timerBattleFuryActive` / `warnBattleFury` depend on auras 69638/72306 on the enemy captain; the script only casts 69637 (`:135,809-810`). Whether 69637 produces those stacks is DBC/proc data, not in script.
- No DBM coverage for: Rocket Artillery impact zones (70609 / 69678, 9 s per rocketeer), heroic add berserk 72525 (320 s after an add is in place: 100 + 70 + 60 + 90, `:406`), captain Taste of Blood 69634 below 65% (`:901-902`), cannon Overheat 69487 (`:2334`), Desperate Resolve 69647 (`:1605`), and the "nobody on deck" instant wipe (`:686-705`).

**Uncertain**
- Time from the pull yell to combat start (DBM 47.5 / 45): depends on the enemy transport path reaching event 22860; not in script.
- Whether DBM's `RegisterCombat("combat")` (`GunshipBattle.lua:8`) pulls at the same moment as `IN_PROGRESS`. The script sends engage frames for both ships at that point (`:840-845`) and the enemy captain puts attackable players in combat on a 1 s check (`:930-942`), but DBM core pull detection was not traced.
- First Below Zero relative to pull: `_firstMageCooldown` is set to creation time + 45 s in the enemy captain's constructor (`:785` / `:1120`), i.e. counted from enemy-ship spawn rather than from combat start, and then still needs the 90% hull trigger. The offset to pull equals 45 s minus the unscripted approach flight.
- Freeze mage run-in: spawn point to freeze slot is about 25.4 yd on The Skybreaker (`:208,307`; enemy mage in a Horde raid) and about 47.3 yd on Orgrim's Hammer (`:209,341`; enemy mage in an Alliance raid), with a random 2 yd spawn offset (`:476-486`). Movement speed and the 69705 cast time are not in script, so DBM's 2.5 s (Horde) / 5 s (Alliance) yell-to-cast assumptions cannot be confirmed, though the ordering agrees.
- Battle Fury stack spell IDs and duration (DBM 17 s), Below Zero cast/channel duration: DBC, not in script.
- Exact creature_text strings and chat types (yell vs say) for all groups above: DB, not in the local checkout.

### 4.4 Deathbringer Saurfang (npc 37813)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Boiling Blood | `timerBoilingBlood`, `NewCDTimer`, 15 @ `Deathbringer.lua:52` | 15.5 @ `:131` | 15.5 | 15-20 | match (DBM repeat = AC min) |
| Blood Nova | `timerBloodNova`, `NewCDTimer`, 20 @ `Deathbringer.lua:53` | 17 @ `:129` | 17 | 20-25 | match (DBM repeat = AC min) |
| Rune of Blood | `timerRuneofBlood`, `NewVarTimer`, `"v20-25"` @ `Deathbringer.lua:51` (carries `-- AC: first 20s, then 20-25s`) | 20 @ `:130` (carries `-- AC: 20s`) | 20 | 20-25 | match |
| Blood Beasts | `timerCallBloodBeast`, `NewNextTimer`, 40 @ `Deathbringer.lua:69` | 30 @ `:127` (carries `-- AC: first 30s, then 40s`); `warnAddsSoon` scheduled at 20 @ `:128` and +30 @ `:219` | 30 | 40 | match |
| Scent of Blood (heroic) | `timerNextScentofBlood`, `NewNextTimer`, 10 @ `Deathbringer.lua:70` | started from `SPELL_SUMMON` when heroic @ `:221-222` | 10 after summon | per summon | match |
| Berserk | `enrageTimer`, `NewBerserkTimer`, `(realm == "Lordaeron" or "Frostmourne") and 420 or 480` @ `Deathbringer.lua:32` | normal: default @ `:123`; heroic: 360 @ `:125` | 480 N / 360 H | - | match (N 480, H 360); the 420 branch would be wrong on AC if the realm were named Lordaeron/Frostmourne |
| Frenzy | `warnFrenzySoon` at <= 33% via `UNIT_HEALTH boss1` @ `Deathbringer.lua:253-257`; `warnFrenzy` on aura 72737 @ `:200-201` | n/a | HP < 31% | once | n/a (no timer); pre-warn depends on `boss1`, see below |
| Mark of the Fallen Champion | `warnMark` / `specwarnMark` on `SPELL_AURA_APPLIED 72293` @ `Deathbringer.lua:187-193` | n/a | energy-driven | energy-driven | n/a |
| Combat start (Alliance) | `timerCombatStart`, `NewCombatTimer`, 47.10 @ `Deathbringer.lua:31` | default on `L.PullAlliance` yell @ `:261-262` | 39.1 + walk if the yell is the boss's `SAY_INTRO_ALLIANCE_2` (23.5 + walk + 15.6) | - | n/a — not decidable from script; equal only if walk = 8.0 s |
| Combat start (Horde) | same timer | 98.72 on `L.PullHorde` yell @ `:266-267` | 87.6 + walk from `SAY_INTRO_HORDE_1` (21.4 + walk + 66.2) | - | n/a — not decidable from script; equal only if walk = 11.1 s |

**Missing or dead warnings**
- No player-relevant AC ability lacks a DBM announce or timer.
- `warnFrenzySoon` is registered as `"UNIT_HEALTH boss1"` (`Deathbringer.lua:23`); DBM-Core drops unit events whose unit id is not in the registered list (`DBM-Core/DBM-Core.lua:815`). The client only has a `boss1` unit if the server sends an encounter frame, and in the ICC script folder only Valithria, Blood Prince Council and Gunship call `SendEncounterUnit`; this script never does. Candidate for "never fires". `warnFrenzy` (aura 72737) is unaffected.
- `specWarnScentofBlood` fires on every `SPELL_CAST_SUCCESS 72769` with no AntiSpam (`Deathbringer.lua:177-178`). In AC every living beast casts it itself (`boss_deathbringer_saurfang.cpp:530`, `:1939`), so expect up to 2 (10-man) or 5 (25-man) special warnings per wave instead of one.
- AC still emits `EMOTE_SCENT_OF_BLOOD` when all beasts are already dead (`:529`, unconditional); DBM cancels its timer in that case (`Deathbringer.lua:246-247`), which is consistent.
- `warnBloodNova` and the Blood Nova timer restart are keyed on `SPELL_CAST_START 73058 72378` (`Deathbringer.lua:17`, `:158`). AC casts 72378 (`:534`); 73058 never appears in the script. Fires only if 72378 has a cast time (DBC, not in script).
- Yell triggers (`CHAT_MSG_MONSTER_YELL`, `Deathbringer.lua:260-272`), both matched with plain `find`:
  - `L.PullAlliance` = "For every Horde soldier that you killed -- for every Alliance dog that fell, the Lich King's armies grew. Even now the val'kyr work to raise your fallen as Scourge." (`localization.en.lua:121`). Should correspond to Deathbringer Saurfang (37813) text group 0 `SAY_INTRO_ALLIANCE_2` (`boss_deathbringer_saurfang.cpp:32`, spoken `:1127`). Note the literal ` -- ` and lower-case `val'kyr`; any punctuation difference breaks the plain match. TODO verify against creature_text (text and that the type is yell).
  - `L.PullHorde` = "Kor'kron, move out! Champions, watch your backs. The Scourge have been..." (`localization.en.lua:122`). Should correspond to High Overlord Saurfang (37187) text group 0 `SAY_INTRO_HORDE_1` (`:48`, spoken `:665`). TODO verify against creature_text.

**Uncertain**
- Walk time of Muradin / High Overlord Saurfang to `firstStepPos` (`:268`): spawn positions and walk speed are DB data, so the pull-timer values 47.10 / 98.72 cannot be confirmed. The two DBM values imply different walk times (8.0 s vs 11.1 s) to the same point.
- Cast time of 72378 (decides whether `SPELL_CAST_START` exists) and the Blood Link tick period: DBC, not in script.
- Whether the core sends an encounter frame automatically on `SetBossState(IN_PROGRESS)` (`:399`): `InstanceScript.cpp` is not in the local clone.
- 25-man / heroic spell ids for Boiling Blood, Rune of Blood, Blood Nova cast: resolved by spell-difficulty data, not in script. DBM lists 72385, 72441, 72442, 72443 for Boiling Blood (`Deathbringer.lua:18`).

### 4.5 Festergut (npc 36626)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Berserk | `berserkTimer`, `NewBerserkTimer`, 300 @ `Festergut.lua:46` | default @ `:76` | 300 | - | match |
| Inhale Blight | `timerInhaledBlight`, `NewVarTimer`, `"v33.5-35.01"` @ `Festergut.lua:41` | `"v28.55-34"` @ `:77` | 25-30 (cast start) | 34 | repeat: match. First: match only if Inhale Blight 69165 has a ~3.5-4 s cast (DBM anchors on the aura, `:133-142`); cast time is DBC, not in script. Otherwise DBM is 3.5-4 s late |
| Pungent Blight | `timerPungentBlight`, `NewCDTimer`, 33.5 @ `Festergut.lua:40` | started at 3rd Inhaled Blight stack @ `:136-139` | 34 after 3rd inhale event | once per cycle (every 136) | match within the cast-time offset (DBM counts from aura, AC from cast start; cast times not in script) |
| Inhale after Pungent | `timerInhaledBlight:Start()` on `UNIT_SPELLCAST_SUCCEEDED boss1` @ `Festergut.lua:182-185` | n/a | 34 after Pungent cast start | - | match on value; trigger depends on `boss1`, see below |
| Gas Spore | `timerGasSporeCD`, `NewVarTimer`, `"v40-45"` @ `Festergut.lua:39` (carries `-- AC: 40-45s, reset to 20-25s on Pungent Blight`) | `"v20-25"` @ `:78` | 20-25 | 40-45 | match |
| Gas Spore after Pungent | `timerGasSporeCD:Start("v20-25")` on Pungent `SPELL_CAST_START` @ `Festergut.lua:101` (carries `-- AC:` comment) | n/a | 20-25 | - | match |
| Gastric Bloat | `timerGastricBloatCD`, `NewVarTimer`, `"v15-17.5"` @ `Festergut.lua:43` (carries `-- AC: 15-17.5s`) | `"v12.6-15"` @ `:79` | 12.5-15 | 15-17.5 | match (DBM min 12.6 vs AC 12.5) |
| Malleable Goo (heroic) | `timerGooCD`, `NewVarTimer`, `"v15-20"` @ `Festergut.lua:44` (carries `-- AC: 15-20s`) | `"v15-20"` @ `:87` under `IsHeroic()` | 15-20 | 15-20 | match |
| Vile Gas | none (only `timerVileGas`, `NewBuffFadesTimer`, 6 @ `Festergut.lua:38` and target warnings @ `:153-161`) | none | 30-40 | 28-35 (>= 20 after a Gas Spore) | DBM missing |
| Gas Spore debuff | `timerGasSpore`, `NewBuffFadesTimer`, 12 @ `Festergut.lua:37` | n/a | duration not in script | - | n/a |
| Gastric Bloat debuff | `timerGastricBloat`, `NewTargetTimer`, 100 @ `Festergut.lua:42` | n/a | duration not in script | - | n/a |
| Stinky Decimate (`Trash.lua`) | `timerDecimate`, `NewNextTimer`, 33 @ `Trash.lua:63`, `warnDecimateSoon` +28 @ `Trash.lua:99` | none | 20-25 | 20-25 | MISMATCH — DBM 33 is above the AC max of 25; the 28 s pre-warning is cancelled by the next cast (`Trash.lua:98`) before it can show |

**Missing or dead warnings**
- Vile Gas (69240) has announces but no cooldown timer although AC casts it on all difficulties with a clean schedule (`boss_festergut.cpp:126`, `:235`, `:222`).
- No announce for the Gaseous Blight release yell (`SAY_FESTERGUT_GASEOUS_BLIGHT`); minor, it coincides with Pungent Blight.
- `UNIT_SPELLCAST_SUCCEEDED boss1` (`Festergut.lua:20`, `:182-186`) restarts the Inhale timer after Pungent Blight. Same `boss1` dependency as Saurfang: this script never calls `SendEncounterUnit`. If `boss1` does not exist, the first Inhale of every later cycle has no bar (the bar only comes back at the first stack, `Festergut.lua:142`). Also note the handler compares against the name of 73032 only, which is fine as long as all Pungent Blight ids share a name.
- `SPELL_CAST_SUCCESS 69278 71221` drives the Gas Spore repeat (`Festergut.lua:106-107`). AC casts it with `CastCustomSpell` and no explicit triggered flag (`:220`); see Uncertain.
- `SPELL_CAST_SUCCESS 72296 72615` drives `specWarnGoo` and the Goo timer (`Festergut.lua:108-111`). AC casts 72296 from Putricide as a triggered spell (`:245`); 72615 never appears in the script.
- No yell-based triggers in this module.

**Uncertain**
- Cast times of 69165 and 69195 (DBC) decide the exact offsets of the three Inhale/Pungent rows.
- Default `triggered` argument of the 4-argument `CastCustomSpell` overload (`Unit.h` is not in the local clone) and whether triggered casts (Gas Spore, balcony Goo) show up as `SPELL_CAST_SUCCESS` in the client log.
- 25-man / heroic ids (71221, 71219, 73031, 73032, 72551-72553, 71218, 73019, 73020, 72101-72103) come from spell-difficulty data, not from the script.
- `EVENT_FESTERGUT_GOO` has no `break` (`:247-248`); it falls into `default`, harmless.
- Text of every `SAY_*` / `EMOTE_*` group lives in the DB.

### 4.6 Rotface (npc 36627)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Slime Spray | `timerSlimeSpray`, `NewNextTimer`, 20 @ `Rotface.lua:36` | 20 @ `:59` | 20 | 20 | match |
| Ooze Flood | `timerWallSlime`, `NewNextTimer`, 25 @ `Rotface.lua:35` | 8 @ `:58` (carries `-- AC: 8s`); restart on yell @ `:183-187` | 8 | 25 | match |
| Vile Gas (heroic) | `timerVileGasCD`, `NewVarTimer`, `"v15-20"` @ `Rotface.lua:39` (carries `-- AC: 15-20s, cast by Putricide (69240)`) | `"v15-20"` @ `:61` under `IsHeroic()` (carries `-- AC: 15-20s`) | 15-20 | 15-20 | match (repeat is restarted on aura application @ `:138-139`, so it runs late by the missile travel time) |
| Mutated Infection | none (only `timerMutatedInfection`, `NewTargetTimer`, 12 @ `Rotface.lua:37`) | none | 14 | 14 on 10-man; 14/12/10/8/6 stepping every 90 s on 25-man | DBM missing |
| Sticky Ooze | `timerStickyOoze`, `NewNextTimer`, 15 @ `Rotface.lua:34`, per caster GUID @ `:91` | none | 5 after ooze spawn | 15 | match (repeat); no first-cast timer |
| Unstable Ooze Explosion | `timerOozeExplosion`, `NewCastTimer`, 4 @ `Rotface.lua:38` | on `SPELL_CAST_START 69839` @ `:93-103` | at 5 stacks | - | n/a (cast time is DBC, not in script) |
| Berserk | none | none | none | - | n/a |
| Precious Decimate (`Trash.lua`) | `timerDecimate`, `NewNextTimer`, 33 @ `Trash.lua:63` | none | 20-25 | 20-25 | MISMATCH — DBM 33 is above the AC max of 25 |
| Precious zombies (`Trash.lua`) | `timerZombies`, `NewNextTimer`, 20 @ `Trash.lua:61` | none | 25-30 | 20-25 | match (DBM = AC repeat min) |

**Missing or dead warnings**
- Mutated Infection has target warnings but no cooldown timer, although AC runs it on a fixed interval (`boss_rotface.cpp:164`, `:299`, `:291-294`).
- `warnStickyOoze` / `timerStickyOoze` fire on every `SPELL_CAST_START 69774` (`Rotface.lua:90-92`). In AC little oozes cast it too (`:404-407`), so with several little oozes alive this announces repeatedly and stacks timers per GUID.
- `specWarnStickyOoze` is keyed on aura 71208 (`Rotface.lua:109`); 71208 never appears in the script (it would come from the 69774 ground effect, DBC).
- Radiating Ooze damage ids 69761, 71212, 73026, 73027 (`Rotface.lua:156`) are not in the script (periodic of 69760, DBC).
- `warnUnstableOoze` on `SPELL_AURA_APPLIED(_DOSE) 69558` (`Rotface.lua:114-115`): AC applies the aura at spawn (`:471`) and then changes stacks with `SetStackAmount` rather than recasting (`:635`, `:698`), so whether a `_DOSE` event reaches the client is not certain. It will always announce stack 1 when a big ooze forms.
- Yell trigger (`CHAT_MSG_MONSTER_YELL`, `Rotface.lua:183-187`, exact match or pattern `find`): `L.YellSlimePipes1` = "Good news, everyone! I've fixed the poison slime pipes!" and `L.YellSlimePipes2` = "Great news, everyone! The slime is flowing again!" (`localization.en.lua:165-166`). Both should be variants of Professor Putricide (36678) text group 2 `SAY_ROTFACE_OOZE_FLOOD` (`boss_rotface.cpp:39`, spoken `:304`). This yell is the only thing that restarts `timerWallSlime`. TODO verify against creature_text (both variants present in group 2, and type is yell).
- If Putricide cannot be found, AC neither yells nor casts the flood but still reschedules (`:302-309`); DBM would then lose the timer.

**Uncertain**
- Cast times of 69508, 69774 and 69839 (DBC) decide whether `SPELL_CAST_START` fires and whether the 4 s explosion bar is right.
- Whether triggered casts by Putricide (69240, `:322`) appear in the combat log before the aura lands; DBM only uses the aura, so this does not affect it.
- Mutated Infection and Vile Gas difficulty ids (71224, 73022, 73023; 71218, 73019, 73020) come from spell-difficulty data.
- Slime Spray keeps a strict 20 s only if nothing else delays the boss; events are skipped while casting (`:267-268`) and DBM's own note at `Rotface.lua:36` records occasional 21.4 / 18.6 pairs.
- Text of every `SAY_*` / `EMOTE_*` group lives in the DB.

### 4.7 Professor Putricide (npc 36678)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Berserk | `berserkTimer`, `NewBerserkTimer`, 600 (437.5 / 450 / 480 only for realm Lordaeron or Frostmourne) @ `Putricide.lua:30` | `Start(-delay)` `:206` | 600 (`:307`) | - | match (non-Warmane branch) |
| Slime Puddle | `timerSlimePuddleCD`, `NewCDTimer`, 35 @ `Putricide.lua:54` | `Start(10-delay)` `:207` | 10 (`:308`) | 35 (`:552`) | match |
| Slime Puddle across a transition | `timerSlimePuddleCD:Update(elapsed, 59)` normal @ `Putricide.lua:236`; heroic 75 (25H) / 85 (10H) @ `:148-149` | - | - | 35 + 24 = 59 normal; 35 + 49 = 84 heroic, same for 10H and 25H (`:552`, `:681`) | normal match; heroic `MISMATCH` (25H 75 vs 84; 10H 85 vs 84) |
| Unstable Experiment | `timerUnstableExperimentCD`, `NewCDTimer`, 35 @ `Putricide.lua:55` | `Start(30-delay)` `:208` | 30-35 (`:309`) | 35-40 (`:558`) | match (DBM = AC minimum) |
| Unstable Experiment after 80 % | same timer: `Cancel()` on Create Concoction `:249`, `Start(30)` in `NextPhase` `:125` | 30 after `NextPhase` | no fresh schedule; the pending event is only pushed by +24 (normal) / +49 (heroic) (`:681`) | 35-40 | `MISMATCH` (DBM fixed 30 s after the drink; AC = time left on the old timer + 24 / 49) |
| Unbound Plague | `timerUnboundPlagueCD`, `NewNextTimer`, 90 @ `Putricide.lua:56` | `Start(20-delay)` heroic `:216` | 20 (`:311`) | 90 (`:625`); 3.5 retry (`:628`) | match |
| Unbound Plague across a transition | `timerUnboundPlagueCD:Update(elapsed, 130)` @ `Putricide.lua:153`, `:158`; 170 for two transitions @ `:156` | - | - | 90 + 49 = 139; two transitions inside one cooldown 90 + 98 = 188 (`:625`, `:681`) | `MISMATCH` (130 vs 139; 170 vs 188) |
| Malleable Goo | `timerMalleableGooCD`, `NewVarTimer`, `"v25-30"` @ `Putricide.lua:79` (`-- AC: 25-30s`) | `Start(15)` in `NextPhase` `:128` | 25-28 (normal) / 50-53 (heroic) after `ChangePhase()` (`:725`) | 25-30 (`:651`) | repeat match; first `MISMATCH` (different anchor: DBM 15 s after drink cast start + 4 / 30; AC counts from transition start, see Uncertain) |
| Malleable Goo across 35 % | `timerMalleableGooCD:Update(elapsed, 44)` normal @ `Putricide.lua:239`; 60 (25H) / 70 (10H) @ `:161-162` | - | - | 25-30 + 24 = 49-54 normal; + 49 = 74-79 heroic | `MISMATCH` (DBM below AC minimum in all difficulties) |
| Choking Gas Bomb | `timerChokingGasBombCD`, `NewCDTimer`, 35.2 @ `Putricide.lua:77` | `Start(25)` in `NextPhase` `:130` | 35-40 (normal) / 60-65 (heroic) after `ChangePhase()` (`:726`) | 35-40 (`:656`) | repeat match; first `MISMATCH` (same anchor problem as Goo) |
| Choking Gas Bomb across 35 % | `timerChokingGasBombCD:Update(elapsed, 59)` normal @ `Putricide.lua:242`; 75 (25H) / 85 (10H) @ `:165-166` | - | - | 35-40 + 24 = 59-64 normal; + 49 = 84-89 heroic | normal match (minimum); 10H match; 25H `MISMATCH` (75 vs 84-89) |
| Mutated Plague | `timerMutatedPlagueCD`, `NewCDTimer`, 10 @ `Putricide.lua:94`; started from aura events `:345`, `:376` | none | 10 after `ChangePhase()` 2→3 (`:731`), effectively the first 10 s tick after re-engage | 10 (`:661`) | repeat match; first `DBM missing` |
| Re-engage after 80 % | `timerReengage`, `NewTimer`, 20 @ `Putricide.lua:108`; `Start(5.5)` on `L.YellTransform1` `:423` | 5.5 | 5.5 after `SAY_TRANSFORM_1` (`:594`) | - | match (only if the yell text matches) |
| Re-engage after 35 % | `timerReengage:Start(8.5)` on `L.YellTransform2` @ `Putricide.lua:426` | 8.5 | 8.5 after `SAY_TRANSFORM_2` (`:601`) | - | match (only if the yell text matches) |
| Drink cast / next phase | `timerNextPhase`, `NewPhaseTimer`, 30 @ `Putricide.lua:107`; `Start(castTime)` with 4 normal / 30 heroic `:247-250`; Guzzle 4 / 20 (25H) / 30 (10H) `:272-274` | - | `SAY_TRANSFORM_*` at `CalcCastTime()` + 2.25 (`:571`, `:578`); heroic adds a 25 s wait before the cast starts (`:463`) | - | n/a (cast time not in script). DBM comments at `:127`, `:137` say "+100 ms"; AC uses +2250 ms. |
| Tear Gas | `warnTearGas`, `NewSpellAnnounce` 71617 @ `Putricide.lua:100`, handler `:232` | - | cast at `ChangePhase()`, normal only (`:685`) | - | match |
| Heroic intermission | `warnVolatileExperiment`, `NewSpellAnnounce` 72843 @ `Putricide.lua:101`, shown from `HeroicIntermission` `:144` via `L.YellHeroicTransition` `:427` | - | `SAY_PHASE_TRANSITION_HEROIC` (`:690`) | - | n/a (yell-driven; 72843 itself is `DBM only`, never cast by AC) |
| Gaseous Bloat | `timerGaseousBloat` `NewTargetTimer` 20 @ `Putricide.lua:52`; `timerGaseousBloatCast` `NewCastTimer` 3 @ `:53` | - | not in script (DBC cast time / duration) | - | n/a |
| Choking Gas explosion | `timerChokingGasBombExplosion`, `NewCastTimer`, 12 (71279) @ `Putricide.lua:78` | - | not in script (bomb NPC auras 71259 / 71280, `:383-384`) | - | n/a |
| Pre-phase warnings | `warnPhase2Soon` at 83 % @ `Putricide.lua:434`; `warnPhase3Soon` at 38 % @ `:438` | - | 80 % (`:403`), 35 % (`:409`) | - | match |

**Missing or dead warnings**
- Malleable Goo: DBM listens for `SPELL_CAST_SUCCESS` 72615 / 72295 / 74280 / 74281 (`Putricide.lua:17`, `:304`). AC casts 70852 triggered (`boss_professor_putricide.cpp:640`, `:648`) and never names any of the four IDs. Whether 70852 produces a 72295-family cast depends on DBC effects (not in script). If it does not, `specWarnMalleableGooCast`, `timerMalleableGooCD` restarts and both sounds never fire. `EMOTE_MALLEABLE_GOO` (= 9) is emitted on every volley and is an available trigger.
- `warnVolatileExperiment` (72843) and the whole heroic stage tracking (`HeroicIntermission`, `Putricide.lua:142-170`) depend on one yell match. `L.YellHeroicTransition` = "Two oozes, one room. So many delightful possibilities!" (`localization.en.lua:194`) should correspond to `SAY_PHASE_TRANSITION_HEROIC` (group 6, `:690`). TODO verify against creature_text. If it does not match, the stage never becomes x.5, none of the `Update()` corrections run, and the guard at `Putricide.lua:227` does not apply.
- `L.YellTransform1` = "Hrm, I don't feel a thing. Wha?! Where'd those come from?" (`localization.en.lua:192`) should correspond to `SAY_TRANSFORM_1` (group 7, `:593`). TODO verify against creature_text.
- `L.YellTransform2` = "Tastes like... Cherry! OH! Excuse me!" (`localization.en.lua:193`) should correspond to `SAY_TRANSFORM_2` (group 8, `:600`). TODO verify against creature_text.
- Ooze / Gas Variable: DBM handles 70352 / 74118 and 70353 / 74119 (`Putricide.lua:350`, `:354`). AC casts only 74118 / 74119 and only in 25-man heroic (`:694`, `:710`, `:715`); in 10H the special warnings never fire, which is correct per script.
- `UNIT_HEALTH` branch `UnitHealth / UnitHealthMax == 0.35` (`Putricide.lua:442`) needs an exact float equality, so the pre-warning cancels at `:443-446` practically never run.
- `SPELL_AURA_REMOVED` 71615 (`Putricide.lua:406`) is debug-only. AC removes Tear Gas with 71620 (`:614`); 71615 does not appear in the script.
- No DBM first-cast timer for Mutated Plague (AC `:731`).
- No DBM warning on the add explosions themselves (Ooze Eruption 70492 `:1173`, Expunged Gas 70701 `:1081`); only the target debuffs are announced.
- AC emotes `EMOTE_UNSTABLE_EXPERIMENT` (5) and `EMOTE_CHOKING_GAS_BOMB` (10) are not used by DBM (it uses combat-log events instead, which AC does provide: 70351 `:557`, 71255 `:655`).

**Uncertain**
- Cast times of Tear Gas, Create Concoction and Guzzle Potions per difficulty are DBC data (`CalcCastTime()` at `:571`, `:578`); the local AC checkout has no `SpellInfoCorrections.cpp` or SQL. DBM hardcodes 4 / 30 and 4 / 20 / 30 (`Putricide.lua:247`, `:272`); not verifiable here.
- Length of the heroic intermission: AC waits 25 s at the table (`:463`) and then casts the drink with its DBC cast time. If the heroic cast time is 20-30 s as DBM assumes, Goo (due 50-53 s) and Gas Bomb (due 60-65 s) become due while the boss is still casting and are held by the casting gate (`:529`), so they would fire right at cast end, not 15 / 25 s after it as DBM predicts (`Putricide.lua:128`, `:130`).
- Normal-mode equivalent of DBM's "after `NextPhase`" values: `NextPhase` runs at drink cast start + 4 s (`Putricide.lua:247-251`), and the drink starts at 2.5 s + run time to the table after `ChangePhase()` (`:686`, `:562`, `:463`). Assuming the 4 s cast, AC Goo is 18.5-21.5 s minus the run time after `NextPhase` (DBM 15) and Gas Bomb 28.5-33.5 s minus the run time (DBM 25). Run time (`MoveCharge` speed 15.0, `:562`) depends on boss position.
- Whether the two triggered heroic Unstable Experiment casts (`:691-692`) emit `SPELL_CAST_START` on the client.
- Whether `Talk()` groups 6 / 7 / 8 are yells (needed for `CHAT_MSG_MONSTER_YELL`); text type is in creature_text.
- `berserkTimer` value depends on `DBM:GetMyPlayerInfo()` realm name (`Putricide.lua:27-30`); the 600 branch applies on any realm not named Lordaeron or Frostmourne.

### 4.8 Blood Prince Council (npc 37970 Valanar, 37972 Keleseth, 37973 Taldaram)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Berserk | `berserkTimer`, `NewBerserkTimer`, 600 (360 only for realm Lordaeron or Frostmourne) @ `BPCouncil.lua:41` | `Start(-delay)` `:113` | 600 on each prince (`:281`, `:544`, `:839`) | - | match (non-Warmane branch) |
| Invocation of Blood (target switch) | `timerTargetSwitch`, `NewTimer`, 46.5 @ `BPCouncil.lua:40` | `Start(45-delay)` `:116` (`-- AC: first 45s, then 46s`) | 45 (`:842`) | 46 (`:1035`), plus the visual's travel time before the aura lands | first match; repeat `MISMATCH` (minor: default 46.5 vs 46; restarted from the aura each time so no drift) |
| Target switch pre-warning | `warnTargetSwitchSoon` @ `BPCouncil.lua:37`; `Schedule(40-delay)` `:114`, `Schedule(42)` `:192`, `:212`, `:231` | 40 | 45 | 46 | n/a (5 s lead on the first, 4 s on later ones) |
| Empowered Shock Vortex | `timerEmpoweredShockVortex`, `NewCDTimer`, 30 @ `BPCouncil.lua:73` | `Start(15-delay)` `:117` | 15-20 (`:841`); Valanar is empowered at pull (`:833`) | 30 (`:1054`) | match (DBM = AC minimum) |
| Shock Vortex | `timerShockVortex`, `NewCDTimer`, 18.2 @ `BPCouncil.lua:72` | none at pull; carried over from the empowered timer on a switch (`:215-221`, `:234-240`) | - | 18-23 (`:1060`) | match (inside range) |
| Kinetic Bomb | `timerKineticBombCD`, `NewCDCountTimer`, 20.5 @ `BPCouncil.lua:57` | `Start(19.8-delay, 1)` `:118` | 18-24 (`:840`) | 20.5 (25-man) / 30.5 (10-man) (`:1047`); DBM uses the same pair at `:317` | match (first is inside the range but above the AC minimum 18) |
| Dark Nucleus (Shadow Resonance) | `timerDarkNucleusCD`, `NewVarTimer`, `"v10-15"` @ `BPCouncil.lua:103` | `Start("v10-15")` `:119` | 10-15 (`:282`) | 10-15 (`:423`) | match |
| Conjure Flame (not empowered) | `timerConjureFlamesCD`, `NewCDTimer`, 15.3 @ `BPCouncil.lua:91`; started at `:180` | none | 20 (`:546`) | 20-25 (`:710`) | `MISMATCH` (15.3 is below the AC minimum 20) and first `DBM missing` |
| Conjure Empowered Flame | same timer, started at `:183` | - | - | 15 (`:705`) | `MISMATCH` (minor: 15.3 vs 15) |
| Glittering Sparks | `timerGlitteringSparksCD`, `NewVarTimer`, `"v15-25"` @ `BPCouncil.lua:92`; started at `:326` | none | 12-15 (`:545`) | 15-25 (`:699`) | repeat match; first `DBM missing` |
| First-pull RP | `timerCombatStart`, `NewCombatTimer`, 29 @ `BPCouncil.lua:39`; `Start()` on `L.FirstPull` `:332` | 29 | princes stand up and become attackable 14 after `SAY_INTRO_1` (`:1135`, `:1163-1180`) | - | `MISMATCH` (29 vs 14, assuming `L.FirstPull` is `SAY_INTRO_1`) |
| Shadow Prison | `timerShadowPrison`, `NewBuffFadesTimer`, 10 @ `BPCouncil.lua:48` | - | not in script (72999 duration is DBC) | - | n/a |
| Shock Vortex explosion delay | none | - | 4.5 after the vortex is summoned (`:911`) | - | `DBM missing` (minor) |

**Missing or dead warnings**
- Kinetic Bomb is keyed on `UNIT_SPELLCAST_SUCCEEDED` from `boss1 boss2 boss3` with `spellName == GetSpellInfo(72080)` (`BPCouncil.lua:30`, `:312`). In AC, Valanar himself casts 72053 (`boss_blood_prince_council.cpp:1044`); 72080 is cast by the summoned `NPC_KINETIC_BOMB_TARGET` (`:908`). The warning, the count and the 20.5 / 30.5 timer fire only if 72053 and 72080 share a localized name and the boss unit event is delivered. Candidate for "never fires"; a `SPELL_CAST_START/SUCCESS` 72053 handler would not depend on either.
- Glittering Sparks timer is keyed the same way on the name of 71807 (`BPCouncil.lua:325`). AC casts 71806 (`:698`) and then the effect-value spell triggered (`:1516`). Same name dependency.
- Empowered Flames target warning uses `CHAT_MSG_RAID_BOSS_EMOTE` with `L.EmpoweredFlames` = "Empowered Flames speed toward (%S+)!" (`localization.en.lua:228`, handler `BPCouncil.lua:289-290`). It should correspond to `EMOTE_TALDARAM_FLAME` (group 3), emitted with the chosen target when a Ball of Inferno Flame is summoned (`:604-605`). TODO verify against creature_text (text and that the type is a boss emote).
- `L.FirstPull` = "Foolish mortals. You thought us defeated so easily? The San'layn are the Lich King's immortal soldiers! Now you shall face their might combined!" (`localization.en.lua:227`, handler `BPCouncil.lua:330-332`). It should correspond to the intro NPC's `SAY_INTRO_1` (group 0, `:1133`), the first line of the RP; `SAY_INTRO_2` (group 1, `:1165`) is said at the moment the princes stand up. TODO verify against creature_text.
- Empowered Shock Vortex handler lists 73037 / 73038 / 73039 "drycoded from wowhead" (`BPCouncil.lua:171`). AC only names 72039 (`:1052`); the variants are DBC difficulty entries, not in script.
- No DBM pull timers for the first Conjure Flame (AC 20 s, `:546`) or first Glittering Sparks (AC 12-15 s, `:545`).
- No DBM warning for Keleseth's Shadow Lance / Empowered Shadow Lance (71405 / 71815, `:427`); tank-relevant, no AC event timer either.
- AC emits `EMOTE_VALANAR_SHOCK_VORTEX` (3, `:1053`) and `EMOTE_*_INVOCATION` (1, `:1033`); DBM uses combat-log events for both (72039 cast start, 70952 / 70981 / 70982 aura), which AC provides.

**Uncertain**
- Whether Valanar's 70952 at pull (`:833`, `:968`) reaches the client as `SPELL_AURA_APPLIED` or as a refresh (he already has the aura from `ACTION_STAND_UP` / `ResetPrince`, `:963`, `:886`). If it is an apply while DBM is already in combat, `BPCouncil.lua:189-194` would overwrite the 45 s pull timer with 46.5.
- Travel time of the handover visuals 71080 / 71081 / 71070 between the event (`:1032`) and the aura application in `SpellHit`.
- Localized names of 72053 vs 72080 and 71806 vs 71807 (see dead-warning bullets); DBC, not in script.
- Whether `SPELL_SUMMON` is logged with ID 71943 (DBM trigger at `BPCouncil.lua:283`); AC casts 71943 (`:422`), the summon effect layout is DBC.
- Cast times of 72037 / 72039 / 71718 / 72040 (events are held while a prince is casting, `:411`, `:688`, `:1000`), so real intervals can exceed the scheduled values.
- creature_text content and types for all groups; not available in the local checkout.

### 4.9 Blood-Queen Lana'thel (npc 37955)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Berserk | `berserkTimer`, `NewBerserkTimer`, 330 (300 only for realm Lordaeron or Frostmourne) @ `Lanathel.lua:57` | `Start(-delay)` `:79` | 330 (`:215`) | - | match (non-Warmane branch) |
| First Vampiric Bite | `timerFirstBite`, `NewNextTimer`, 15 @ `Lanathel.lua:48` | `Start(-delay)` `:80` (= 15) | 15 (`:216`) | none | match |
| Pact of the Darkfallen | `timerNextPactDarkfallen`, `NewNextTimer`, 30 @ `Lanathel.lua:49` | `Start(20-delay)` `:81` (`-- AC: 20s`) | 20 (`:219`) | 30 (`:447`); DBM `Start(30)` `:72` | match |
| Pact after air phase | `timerNextPactDarkfallen:Restart(25)` on Incite Terror @ `Lanathel.lua:198` | 25 after 73070 | 5 after landing (`:320`); landing is 2.5 + 7 = 9.5 s plus the two flight legs after Incite Terror (`:306`, `:312`) | 30 | match (approximately; estimated ~24 s, see Uncertain) |
| Swarming Shadows | `timerNextSwarmingShadows`, `NewNextTimer`, 30.5 @ `Lanathel.lua:50` | `Start(-delay)` `:84` (= 30.5) | 30 (`:220`) | 30 (`:474`); DBM restarts 30.5 from the emote `:236` | `MISMATCH` (minor: 30.5 vs 30) |
| Swarming Shadows after air phase | `timerNextSwarmingShadows:Restart()` (= 30.5) on Incite Terror @ `Lanathel.lua:195` | 30.5 after 73070 | 20 after landing (`:321`) = at least 29.5 s plus the two flight legs after Incite Terror | 30 | `MISMATCH` (DBM too early; estimated AC ~39 s, see Uncertain) |
| Incite Terror / air phase | `timerNextInciteTerror`, `NewNextTimer`, 100 @ `Lanathel.lua:47` | `Start(124-delay)` 10-man `:93`; `Start(127-delay)` 25-man `:97` | 124 / 127 (`:222`) plus the walk to the centre before the cast (`:501`, `:304`) | 120 (10-man) / 100 (25-man) (`:305`) plus the walk; DBM `Start(120)` `:202` / `Start()` `:206` | match (same numbers; AC cast is later by the walk time) |
| Twilight Bloodbolt | `timerBloodBoltCD`, `NewVarTimer`, `"v10-15"` (off by default) @ `Lanathel.lua:53`; started at `:211` | none | 15-25 (`:221`) | 10-15 (`:493`) | repeat match; first `DBM missing` |
| Delirious Slash | none | - | 10-12 (`:218`) | 20-24 (`:427`) | `DBM missing` |
| Bloodbolt Whirl | `timerBloodBolt`, `NewBuffActiveTimer`, 6 @ `Lanathel.lua:52` | - | not in script (aura duration); AC flies down 7 s after the whirl starts (`:312`) | - | n/a |
| Incite Terror duration | `timerInciteTerror`, `NewBuffActiveTimer`, 4 @ `Lanathel.lua:51` | - | not in script | - | n/a |
| Frenzied Bloodthirst | `timerBloodThirst`, `NewBuffFadesTimer`, 10 @ `Lanathel.lua:54`; 15 on 10-man `:142` | - | not in script (duration is DBC) | - | n/a |
| Essence of the Blood Queen | `timerEssenceoftheBloodQueen`, `NewBuffFadesTimer`, 60 @ `Lanathel.lua:55`; 75 on 10-man `:157` | - | not in script (duration is DBC) | - | n/a |
| Blood Mirror | `warnBloodMirror` announce only @ `Lanathel.lua:28`, `:130-131` | - | checked every 2.5 (`:217`, `:408`) | - | n/a |

**Missing or dead warnings**
- Delirious Slash (71623; AC 10-12 s first, 20-24 s repeat, `:218`, `:427`) has no DBM announce or timer.
- No DBM first-cast timer for Twilight Bloodbolt (AC 15-25 s, `:221`).
- No DBM timer for the end of the air phase / landing; the two post-air timers are anchored on Incite Terror instead (`Lanathel.lua:192-200`).
- Swarming Shadows depends on `CHAT_MSG_RAID_BOSS_EMOTE` matching `L.SwarmingShadows` = "Shadows amass and swarm around (%S+)!" (`localization.en.lua:241`, handler `Lanathel.lua:233-236`). It should correspond to `EMOTE_SWARMING_SHADOWS` (group 5), emitted with the target at `:469`. TODO verify against creature_text. If the text or type differs, the target warning, the icon and every `timerNextSwarmingShadows` restart after the pull are dead; AC's 71264 cast (`:471`) is an available combat-log alternative.
- This module has no `CHAT_MSG_MONSTER_YELL` handler. `L.YellFrenzy` = "I'm hungry!" (`localization.en.lua:242`) is only the text of the player's own chat yell (`yellBloodthirst`, `Lanathel.lua:42`, `:140`), not a trigger.
- AC emits `EMOTE_BLOODTHIRST` (3, `:738`), `SAY_MIND_CONTROL` (2, `:753`), `SAY_AIR_PHASE` (7, `:311`) and `EMOTE_BERSERK_RAID` (12, `:345`); DBM uses none of them (it uses aura events 70877 / 70923 / 71772, which AC provides).
- DBM aura IDs 71474, 71473, 71525, 71530-71533 (`Lanathel.lua:14`, `:135`, `:147`) do not appear in the AC script; AC names only the base IDs 70877 / 70867 / 70879 (`:52-55`) and resolves variants by DBC. Not dead by script evidence, just unverifiable here.

**Uncertain**
- Flight time of each air leg: `MoveTakeoff` / `MoveLand` with third argument `0.642857f * 7.0f` (= 4.5, `:510`, `:513`) over the 21.75 yd height difference between `centerPos` and `airPos` (`:126-127`). If that argument is yd/s, each leg is about 4.8 s, giving landing about 19 s, Pact about 24 s and Swarming Shadows about 39 s after Incite Terror. Derived, not stated in the script.
- Walk time from her position to `centerPos` before Incite Terror (`:501`); it adds to both the first air phase and every interval.
- Cast time / channel duration of 73070 and 71772 (events are held while casting, `:339-340`).
- What applies Frenzied Bloodthirst when Essence runs out, and the Essence / Bloodthirst durations per difficulty: not in script (DBC).
- Whether the event at 15 s finds a valid bite target; if `SelectTarget` returns nothing the bite is never retried (`:351-361`).
- creature_text content and types for groups 5 and 3; not available in the local checkout.

### 4.10 Valithria Dreamwalker (npc 36789)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Portals | `timerNextPortal`, `NewCDCountTimer`, 45 @ `Valithria.lua:38` | `Start(nil, 1)` = 45 @ `Valithria.lua:147` | 45-48 (`:320`) | 45-48 (`:446`) | `match` for the first bar (AC minimum). Repeat is `MISMATCH`/dead: restart happens only in `Portals()` (`Valithria.lua:135`), called from `UNIT_SPELLCAST_SUCCEEDED boss1` when the spell NAME equals that of 71305/71987 (`Valithria.lua:59-60`, `:224-228`). In AC, Valithria casts 72224 at the event; 71305/71987 are cast 15 s later by the pre-effect trigger NPC (`:405`, `:410`, `:180`). See Missing/dead. |
| Portals open / close | `timerPortalsOpen` `NewTimer` 15 @ `Valithria.lua:39`; `timerPortalsClose` `NewTimer` 10 @ `Valithria.lua:40` | started in `Portals()` (`Valithria.lua:131-133`) | open = event + 15 (`:405`/`:410`) | - | `match` on the 15 s value only if `Portals()` fires at the 72224 cast; if it fires on 71305/71987 the bar is 15 s late. Close time (portal NPC lifetime) not in script. |
| Berserk | `berserkTimer`, `NewBerserkTimer`, 420 @ `Valithria.lua:50` | `Start(-delay)` heroic only @ `Valithria.lua:143-144` | 420 heroic (`:322`) | - | `match` (AC handler only yells, `:438-440`). |
| Gluttonous Abomination wave | `timerAbom`, `NewNextCountTimer`, 50 @ `Valithria.lua:45` | 22 @ `Valithria.lua:155`; then 60, 55, 55, 55, 50, 45 ... floor 5 (`Valithria.lua:107-123`) | 5 + aura period (`:594`; period not in script) | period, period, then -3 s per wave, floor 5 (`:1203`, `:1220`) | `MISMATCH`: DBM shrinks 5 s per wave after a 55/55/55 plateau, AC shrinks 3 s per wave from the third interval. DBM's "22 then 60" shape cannot come out of the AC formula for any single amplitude (first interval = full amplitude). |
| Blazing Skeleton wave | `timerBlazingSkeleton`, `NewNextTimer`, 50 @ `Valithria.lua:44` | 53 @ `Valithria.lua:153`; then 60, 55, 50 ... floor 5 (`Valithria.lua:99-105`) | 30 + aura period (`:598`; period not in script) | period, period, then -5 s per wave, floor 5 (`:1200`, `:1220`) | `MISMATCH` (shape): same 5 s step and 5 s floor, but AC repeats the full interval twice before decaying and DBM's first value (53) is not "30 + 60". Needs the DBC amplitude. |
| Suppresser wave | `timerSuppressers`, `NewNextCountTimer`, 60 @ `Valithria.lua:46` | 28 @ `Valithria.lua:158`; then 58, 56, 50, 50, 50 ... (`Valithria.lua:62-97`, "dummy values" comment `:88`) | 10 + aura period (`:595`; period not in script) | period, period, then -2 s per wave, floor 5 (`:1206`, `:1220`) | `MISMATCH`: DBM goes flat at 50 after wave 4, AC keeps shrinking 2 s per wave. |
| Blistering Zombie wave | none (comment only @ `Valithria.lua:141`) | - | 15 + aura period (`:596`) | -1 s per wave, floor 5 (`:1209`) | `DBM missing` |
| Risen Archmage wave | none (comment only @ `Valithria.lua:140`) | - | 20 + aura period (`:597`) | -1 s per wave, floor 5 (`:1209`) | `DBM missing` |
| Lay Waste | `timerLayWaste`, `NewBuffActiveTimer`, 12 @ `Valithria.lua:37` (aura 69325/71730, `Valithria.lua:195-198`) | - | 15-20 after skeleton engages (`:880`) | 15-20 (`:902`) | `n/a` for duration (aura length not in script); `DBM missing` for a next-cast timer. |
| Gut Spray | `timerGutSpray`, `NewBuffFadesTimer`, 12 @ `Valithria.lua:42` | - | 10-13 (`:1051`) | 10-13 (`:1081`) | `n/a` (debuff duration not in script); no cast timer in DBM. |
| Mana Void | `warnManaVoid` announce on 71179/71741 @ `Valithria.lua:177-178` | - | 20-25 (`:678`) | 20-25 (`:741`) | `n/a` (announce only; AC casts 71179). |
| Column of Frost | none | - | 10-20 (`:679`) | 15-25 (`:746`) | `DBM missing` |
| Emerald Vigor / Twisted Nightmares | `timerHealerBuff`, `NewBuffFadesTimer`, 40 @ `Valithria.lua:41` | - | - | - | `n/a` (duration not in script). |
| Encounter end | `DBM:EndCombat` on `SPELL_CAST_START` 71189 @ `Valithria.lua:170-171` | - | 71189 cast at 100 % (`:339`) | - | `match` (fires only if 71189 has a cast time; not in script). |

**Missing or dead warnings**
- Portal detection (candidate "never fires" / "15 s late"): DBM calls `Portals()` only from `UNIT_SPELLCAST_SUCCEEDED boss1` with the localized name of 71305 or 71987 (`Valithria.lua:59-60`, `:224-228`). AC: Valithria (boss1) casts `SPELL_PRE_SUMMON_DREAM_PORTAL` 72224 (`boss_valithria_dreamwalker.cpp:445`); 71305/71987 are cast by NPC 38186/38429 with Valithria only as original caster, 15 s later (`:405`, `:410`, `:180`). Result: `warnPortal`, `warnPortalOpen`, `timerPortalsOpen/Close`, `warnPortalSoon` and every `timerNextPortal` after the first depend on whether the client attributes that cast to boss1 and on the name of 72224 (both outside the script).
- Yell fallback is commented out (`Valithria.lua:231-242`) although `CHAT_MSG_MONSTER_YELL` is still registered (`Valithria.lua:20`). `L.YellPortals` = "I have opened a portal into the Dream. Your salvation lies within, heroes..." (`localization.en.lua:274`) should correspond to `SAY_VALITHRIA_DREAM_PORTAL` (group 1), which AC emits only on non-heroic (`:442-443`), so it cannot drive heroic. TODO verify against creature_text.
- `L.YellPull` = "Intruders have breached the inner sanctum. Hasten the destruction of the green dragon! Leave only bones and sinew for the reanimation!" (`localization.en.lua:273`) is not referenced in `Valithria.lua`; it should correspond to the controller's `SAY_LICH_KING_INTRO` (group 0, `:592`). TODO verify against creature_text.
- No DBM warning or timer: Column of Frost (70704/70702), Frostbolt Volley (70759), Acid Burst (70744), Blistering Zombie and Risen Archmage waves.
- DBM tracks "Corrosion" 70751/71738/72022/72023 (`Valithria.lua:15`, `:192`); no such spell is cast by the AC script (not in script; would come from creature data). 72023 appears in both the Corrosion list and the Fireball list (`Valithria.lua:166` vs `:192`).
- `warnSupression` keys on `SPELL_CAST_SUCCESS` 70588 (`Valithria.lua:179`); AC casts 70588 non-triggered from each suppresser (`:962`), so this should fire.
- Mana Void GTFO keys on damage IDs 71086/71743/72030 (`Valithria.lua:217`); none appear in the AC script (DBC-triggered, not in script).

**Uncertain**
- Amplitude (period) of timer auras 70912-70916 and whether they tick on application: not in script. All first-wave times and base intervals depend on it.
- Cast time of the timer auras (cast with `triggered = false`, `:627-639`): not in script.
- Name of 72224 and which unit the client reports for the 71305/71987 cast: not in script; decides whether DBM's portal handler fires and when.
- Portal NPC lifetime after opening (DBM "Portals close" 10 s): not in script; the pre-effect NPC despawns 6 s after the summon cast (`:405`, `:182`).
- Whether DBM's `RegisterCombat("combat")` on 36789 engages, given Valithria never enters combat (`:424`) and only gets `ENCOUNTER_FRAME_ENGAGE` (`:317`): DBM-core behaviour, not determinable here.
- Heroic berserk has no effect in this script beyond the yell (`:438-440`); any hard enrage would be elsewhere.

### 4.11 Sindragosa (npc 36853)

**DBM vs AC**
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Berserk | `berserkTimer`, `NewBerserkTimer`, 600 (420 only if realm == "Frostmourne") @ `Sindragosa.lua:27` | `Start(-delay)` @ `Sindragosa.lua:206` | 600 (`:327`) | - | `match` (600 branch). |
| Air phase | `timerNextAirphase`, `NewTimer`, 110 @ `Sindragosa.lua:50` | 50 @ `Sindragosa.lua:207`; restarted on air yell @ `Sindragosa.lua:417` | 50 (`:328`) | 110 from take-off/yell (`:586`, yell `:575`) | `match` |
| Ground phase (landing) | `timerNextGroundphase`, `NewTimer`, 44.2 @ `Sindragosa.lua:51` | started on air yell @ `Sindragosa.lua:418`; fallback landing at 45.2 @ `Sindragosa.lua:420` | 30.5 s scripted + 2 flights + take-off/landing (movement, not in script) | - | `n/a` - cannot be verified from the script. |
| Frost Breath | `timerNextFrostBreath`, `NewVarTimer`, "v20-25" @ `Sindragosa.lua:52` (carries `-- AC: 20-25s`) | none in `OnCombatStart`; started on cast @ `Sindragosa.lua:231` | 8-12 (`:331`); 7-10 after landing (`:631`) | 20-25 (`:535`) | repeat `match`; first cast and post-landing cast: `DBM missing`. |
| Tail Smash | `timerTailSmash`, `NewVarTimer`, "v22-27" @ `Sindragosa.lua:60` (carries `-- AC: 22-27s`) | 20 @ `Sindragosa.lua:209`; 19 after landing @ `Sindragosa.lua:446` (`19-timeOffset` in fallback @ `:188`) | 20 (`:330`); 19-23 after landing (`:630`) | 22-27 (`:526`) | `match` (landing value = AC minimum; DBM starts it at "boss has a target", AC at `EVENT_LAND_GROUND`, so it runs late by the descent time). |
| Unchained Magic | `timerUnchainedMagic`, `NewVarTimer`, "v30-35" @ `Sindragosa.lua:57` (carries `-- AC: 30-35s, 12-17s after landing`) | 10 @ `Sindragosa.lua:210`; "v12-17" after landing @ `Sindragosa.lua:445` | 9-14 (`:332`); 12-17 after landing (`:632`) | 30-35 (`:544`) | `match` (10 is inside 9-14; DBM shows a fixed 10, not the range). |
| Icy Grip / Blistering Cold (first) | `timerNextBlisteringCold`, `NewCDTimer`, 65 @ `Sindragosa.lua:53` (carries `-- AC: P3 repeat 65-70s`) | 31.6 @ `Sindragosa.lua:208` | 33.5 fixed (`:333`) | - | `MISMATCH`: DBM 1.9 s below the AC fixed value. |
| Icy Grip after landing | same timer | "v35-40" @ `Sindragosa.lua:447` (carries `-- AC: Icy Grip 35-40s after landing`) | 35-40 (`:633`) | - | `match` (same landing-offset caveat as Tail Smash). |
| Icy Grip repeat before 35 % | same timer, 65 started on every 70117 `SPELL_CAST_SUCCESS` @ `Sindragosa.lua:243` | - | - | none: only rescheduled when `_isThirdPhase` (`:557-558`) | `DBM only` in ground phases 1..n (bar runs until cancelled by the next air yell, `Sindragosa.lua:415`). |
| Icy Grip in phase 3 | same timer | `Restart(35)` @ `Sindragosa.lua:432` | 35-40 after `SAY_PHASE_2` (`:641`) | 65-70 after Blistering Cold = 66-71 after Icy Grip (`:549`, `:558`); can be pushed to +8 by Ice Tomb (`:653-654`) | first `match` (AC minimum); repeat 65 is 1 s under the AC minimum measured from the Icy Grip cast - close, note it. |
| Blistering Cold cast | `timerBlisteringCold`, `NewCastTimer`, 6 @ `Sindragosa.lua:56`, from 70117 @ `Sindragosa.lua:242` | - | Icy Grip + 1 s + cast time of 70123 (`:549`; cast time not in script) | - | `n/a` (needs DBC cast time). |
| Frost Beacon (phase 3) | `timerNextBeacon`, `NewVarCountTimer`, "v18-22" @ `Sindragosa.lua:54` (carries `-- AC: P2 18-22s`) | `Start(7, 1)` @ `Sindragosa.lua:428` | 7-10 after `SAY_PHASE_2` (`:640`) | 18-22 (`:656`) | `match` (7 = AC minimum). |
| Frost Beacon (air phase) | announce only; `maxBeacon` 6 / 5 / 2 @ `Sindragosa.lua:285` | - | on arrival at air position (`:423`) | once per air phase | `match` on counts: RAID_MODE(2,5,2,6) (`:423`). No timer. |
| Beacon -> tomb | `timerBeaconIncoming`, `NewTargetTimer`, "d7" @ `Sindragosa.lua:55` | - | aura duration/period of 70126 not in script | - | `n/a` |
| Frost Bomb | none | - | arrival + 7 (`:426`) | 6, 4 bombs (`:622`, `:619`); explosion 5.5 s after spawn (`:479`) | `DBM missing` |
| Mystic Buffet | `timerNextMysticBuffet`, `NewNextTimer`, 6 @ `Sindragosa.lua:77`; `timerMysticBuffet` fades 8 @ `Sindragosa.lua:76` | started on phase-2 yell @ `Sindragosa.lua:433`, re-cycled every 6 @ `Sindragosa.lua:193-196` | aura cast at phase 3 (`:642`) | period not in script | `n/a` (period/duration are DBC). |
| Phase 3 pre-warn | `warnPhase2soon` at HP <= 38 % @ `Sindragosa.lua:393` | - | phase 3 at <= 35 % (`:457`) | - | `match` (3 % lead). |
| Cleave | none | - | 10 (`:329`); 13-15 after landing (`:629`) | 10-15 (`:517`) | `DBM missing` (tank-only). |
| Ice Tomb asphyxiation | none | - | 22.5 after tomb spawn (`:693`) | - | `DBM missing` |

**Missing or dead warnings**
- Phase 3 trigger is yell-only: `L.YellPhase2` = "Now, feel my master's limitless power and despair!" (`localization.en.lua:311`, used at `Sindragosa.lua:424`). It should correspond to `SAY_PHASE_2` (group 6); the AC source comment reads "Now feel my master's limitless power and despair!" without the comma (`boss_sindragosa.cpp:39`). DBM matches with `==` / `find`, so a missing comma in the DB text would kill the whole phase-3 block (beacon timer, Mystic Buffet timer, Icy Grip restart, air-phase timer cancel). TODO verify against creature_text.
- Air phase trigger is yell-only: `L.YellAirphase` = "Your incursion ends here! None shall survive!" (`localization.en.lua:310`, used at `Sindragosa.lua:407`) should correspond to `SAY_AIR_PHASE` (group 5); AC comment is identical (`boss_sindragosa.cpp:38`). TODO verify against creature_text.
- If phase 3 is reached while airborne, AC delays `SAY_PHASE_2` until after landing (5 s polling, `:645`) and `EVENT_LAND_GROUND` has already scheduled Icy Grip 35-40 s (`:633`), which is then rescheduled again (`:641`); DBM's landing handler and yell handler can both run a few seconds apart.
- No DBM warning or timer for Frost Bomb (69846/69845), Asphyxiation (71665), Cleave, Backlash (69770).
- `SPELL_AURA_REMOVED 70157` (icon clear, `Sindragosa.lua:372`) matches `SPELL_ICE_TOMB_DAMAGE` 70157.
- Frost Breath IDs in DBM (69649, 71056-71058, 73061-73064 @ `Sindragosa.lua:229`) cover the two base IDs the script casts (`:532`).

**Uncertain**
- Total air-phase duration (DBM 44.2 s): flight and take-off/landing times are movement-driven; only the 30.5 s middle section is in the script.
- Whether the air-phase 69712 cast applies aura 70126 (DBM keys beacons on `SPELL_AURA_APPLIED 70126`, `Sindragosa.lua:256`): DBC effect, not in script. Phase 3 casts 70126 directly (`:652`).
- Period of Mystic Buffet 70128, duration of 70126 / 69766 / 70106, cast time of 70123: not in script.
- `_isInAirPhase` is never initialised (declared `:672`, written only at `:437` and `:574`). If 35 % is reached before the first air phase, the phase-3 check at `:637` reads an indeterminate value.
- Exact DB text of groups 5 and 6 (only source comments available).

### 4.12 The Lich King (npc 36597)

**DBM vs AC**
DBM starts phase timers in `NextPhase()` (`LichKing.lua:271-320`), called from `OnCombatStart` (`:345`) and from the Quake `SPELL_CAST_START` handler (`:450-456`); AC schedules from the same Quake event, so the two references line up.
| Ability | DBM object (`name`, type, value) @ `File.lua:LINE` | DBM first (value passed to `:Start(...)` in OnCombatStart or phase handler, with line) | AC first | AC repeat | Verdict |
|---|---|---|---|---|---|
| Pull RP | `timerCombatStart`, `NewCombatTimer`, 55 @ `LichKing.lua:70` | on `L.LKPull` yell @ `LichKing.lua:688-689`, `:933` | 55 after `SAY_LK_INTRO_1` (sum of `:1317`, `:1409`, `:1444`, `:1420`, `:1438`) | - | `match` if `L.LKPull` is group 0 (TODO verify). |
| Berserk | `berserkTimer`, `NewBerserkTimer`, 900 (720 only for realm "Lordaeron" normal) @ `LichKing.lua:71` | `Start(-delay)` @ `LichKing.lua:277` | 900 (`:706`) | - | `match` (900 branch). |
| Shambling Horror | `timerShamblingHorror`, `NewNextTimer`, 60 @ `LichKing.lua:108` | 20 @ `LichKing.lua:279`; restart on `SPELL_SUMMON` 70372 @ `LichKing.lua:652-658` | cast start 15 (`:707`) | 60 (`:1053`) | repeat `match`; first is `MISMATCH` unless 70372 has a 5 s cast (cast time not in script; DBM counts to the summon). |
| Drudge Ghouls | `timerDrudgeGhouls`, `NewNextTimer`, 30 @ `LichKing.lua:109` | 10 @ `LichKing.lua:280` | 10 (`:708`) | 30 (`:1057`) | `match` |
| Infest (P1) | `timerInfestCD`, `NewCDCountTimer`, 21.2 @ `LichKing.lua:104` | 5.0 @ `LichKing.lua:285` | 5 (`:709`) | 22.5 fixed (`:1061`) | first `match`; repeat `MISMATCH`: DBM 21.2 vs AC fixed 22.5 (1.3 s short). |
| Infest (P2) | same | 12.2 @ `LichKing.lua:296` | 14 after Quake (`:1021`) | 22.5 | `MISMATCH`: DBM 1.8 s early. |
| Necrotic Plague | `timerNecroticPlagueCD`, `NewCDTimer`, 30 @ `LichKing.lua:106` | `Start(-delay)` = 30 @ `LichKing.lua:284` | 30-31 (`:710`) | 30-31 (`:1068`) | `match` (AC minimum). |
| Shadow Trap | `timerTrapCD`, `NewNextTimer`, 15.5 @ `LichKing.lua:110` | `Start(-delay)` heroic @ `LichKing.lua:281-283` | 15.5 heroic (`:712`) | 15.5 (`:1076`) | `match` |
| Horror Enrage | `timerEnrageCD`, `NewCDCountTimer`, "d20" @ `LichKing.lua:107` | 12.3 after `SPELL_SUMMON` @ `LichKing.lua:659`; re-shown at 25 @ `LichKing.lua:449` | 11-14 after the horror engages; engage is forced 5 s after summon (`:1796`, `:862`; events only tick when engaged, `CreatureAI.cpp:350-353`) -> about 16-19 after summon | 20-25 (`:1826`) | repeat `match` (20 = AC minimum, 25 = AC maximum); first is `MISMATCH` (DBM about 4-7 s early) unless the horror is put in combat before the 5 s mark. |
| Transition length | `timerPhaseTransition`, `NewTimer`, 62.5 @ `LichKing.lua:182` | on Remorseless Winter `SPELL_CAST_START` @ `LichKing.lua:411-415` | 62.5 (`:945`, `:957`) | - | `match` |
| Raging Spirit | `timerRagingSpiritCD`, `NewNextCountTimer`, 20 @ `LichKing.lua:183` | 6 in 1.5 @ `LichKing.lua:417`; 5 in 2.5 @ `LichKing.lua:419`; restart on `SPELL_CAST_SUCCESS` 69200: 20 in 1.5 (`:541`), 15 in 2.5 (`:543`) | cast start at 4 in both transitions (`:948`, `:960`) + cast time (not in script) | 20 if HP > 40 %, else 15 (`:1094`) | repeat `match`; first `MISMATCH`: AC uses the same 4 s in both transitions, so DBM's 6 and 5 cannot both be right. |
| Soul Shriek | `timerSoulShriekCD`, `NewVarTimer`, "v12-15" @ `LichKing.lua:184` | "v18-20" from Raging Spirit cast @ `LichKing.lua:533` | 12-15 after the spirit spawns (`:2230`) | 12-15 (`:2317`) | repeat `match`; first `MISMATCH` (DBM 18-20 vs AC 12-15). |
| Ice Spheres | no timer; target announce only (`warnIceSpheresTarget` @ `LichKing.lua:174`, via mouseover/target of npc 36633 @ `:868-902`) | - | 8 (`:947`, `:959`) | 7.5 (`:1089`) | `DBM missing` (timer). |
| Pain and Suffering | none (range frame option on 72133 @ `LichKing.lua:186`) | - | 3.5 (`:946`) | 1.25-1.75 H / 1.75-2.25 N (`:1085`) | `DBM missing` |
| Val'kyr | `timerSummonValkyr`, `NewCDCountTimer`, 45.2 @ `LichKing.lua:141` | 17 @ `LichKing.lua:292`; restart on `UNIT_SPELLCAST_SUCCEEDED` name of 74361/69037 @ `LichKing.lua:843-849` | 20 after Quake (`:1022`) | 45 (`:1146`); can be pushed to +5 by Defile (`:1114`) | `MISMATCH` first (DBM 3 s early); repeat 45.2 vs 45 is 0.2 s over (close). |
| Soul Reaper (P2) | `timerSoulreaperCD`, `NewCDCountTimer`, 30.5 @ `LichKing.lua:139` | 40 @ `LichKing.lua:293` | 40 (`:1023`) | 30.5 (`:1136`) | `match` |
| Defile (P2) | `timerDefileCD`, `NewCDCountTimer`, 32 @ `LichKing.lua:140` | 37.5 @ `LichKing.lua:295` | 38 (`:1024`) | 32.5 (`:1123`) | `MISMATCH` (minor): first 0.5 s early, repeat 0.5 s under the AC fixed value. The P3 line already carries `-- AC: 38s`; this one does not. |
| Soul Reaper (P3) | same | 37.5 @ `LichKing.lua:308` | 40 after Quake 2 (`:1036`) | 30.5 | `MISMATCH`: DBM 2.5 s early. |
| Defile (P3) | same | 38 @ `LichKing.lua:310` (carries `-- AC: 38s`) | 38 (`:1037`) | 32.5 | `match` first; repeat as above. |
| Vile Spirits | `timerVileSpirit`, `NewNextTimer`, 30.5 @ `LichKing.lua:163` | 17 @ `LichKing.lua:307` | 20 after Quake 2 (`:1038`) | 30 (`:1158`) | `MISMATCH`: first 3 s early; repeat 0.5 s over. |
| Harvest Soul (normal) | `timerHarvestSoulCD`, `NewNextTimer`, 75 @ `LichKing.lua:162` | 13.6 @ `LichKing.lua:313`; restart on `SPELL_CAST_SUCCESS` @ `LichKing.lua:548-550` | cast start 14 (`:1039`) + cast time (not in script) | 75 (`:1165`) | repeat `match`; first `MISMATCH` (DBM at least 0.4 s early). |
| Harvest Soul victim | `timerHarvestSoul`, `NewTargetTimer`, 6 @ `LichKing.lua:161` | - | teleport 6.25 after the carrier spawns (`:2968`) | - | `match` (approx.). |
| Harvest Souls (heroic) | `timerHarvestSoulCD` | 13.6 @ `LichKing.lua:313`; then 58.72 after leaving the room @ `LichKing.lua:325` | 14 (`:1039`) | 100-110 from the Harvest Souls event (`:1181`) | first as above; repeat `n/a`-dependent: DBM = Restore Soul cast start + 40 + 58.72; AC Restore Souls starts at Harvest + 8 (`:1180`, `:3099`), giving Harvest + 106.72, inside 100-110 only if 73650 is a 40 s cast (not in script). |
| Frostmourne room length | `timerRestoreSoul`, `NewCastTimer`, 40 @ `LichKing.lua:164`; `leftFrostmourne` scheduled at 40 @ `LichKing.lua:487` | on `SPELL_CAST_START` 73650 @ `LichKing.lua:484-487` | 73650 cast at room start + 2 (`:3157`); return on spell resolve + 1 (`:3256`, `:752`); fallback Harvest + 55 (`:1176`) | - | `n/a` (cast time of 73650 not in script). |
| Post-room Defile | `timerDefileCD` | 1.5 @ `LichKing.lua:326` | 1 + 0 after teleport back (`:752`, `:1009`) | 32.5 | `match` (0.5 s over). |
| Post-room Soul Reaper | `timerSoulreaperCD` | 3.5 @ `LichKing.lua:329` | 1 + 7-12 = 8-13 after teleport back (`:752`, `:1010`) | 30.5 | `MISMATCH`: DBM 4.5-9.5 s early. |
| Post-room Vile Spirits | `timerVileSpirit` | 7.81 @ `LichKing.lua:331` | pre-room remaining time + 52.5 (`:1177`); with first Harvest at Quake + 14 and Vile at Quake + 20 that is Harvest + 58.5 | 30 | `MISMATCH` (derived): if the room lasts 48 s (8 + 40 s cast, cast time not in script) AC gives about 10.5 s after leaving vs DBM 7.81. |
| Outro RP | `timerRoleplay`, `NewTimer`, 162 @ `LichKing.lua:165` | on `SPELL_CAST_START` 72350 @ `LichKing.lua:491-495` | fixed steps sum to 148.5 s plus walk/jump travel times (`:1338`, `:1513`, `:1538`, `:1342`, `:1572`, `:1577`, `:1587`) | - | `n/a` (travel times runtime-computed, `:1509`). |
| Horror Shockwave | none | - | 20-25 (`:1795`) | 20-25 (`:1822`) | `DBM missing` |
| Normal room deadline | none | - | Destroy Soul 60 after Terenas spawns (`:3104`) | - | `DBM missing` |

**Missing or dead warnings**
- Pull timer is yell-only: `L.LKPull` = "So the Light's vaunted justice has finally arrived? Shall I lay down Frostmourne and throw myself at your mercy, Fordring?" (`localization.en.lua:359`, used at `LichKing.lua:688`). By position in the AC intro it should be `SAY_LK_INTRO_1` (group 0, `boss_the_lich_king.cpp:1315`), 55 s before combat. TODO verify against creature_text.
- `L.LKRoleplay` = "Is it truly righteousness that drives you? I wonder..." (`localization.en.lua:360`) is not referenced anywhere in `LichKing.lua` (dead string). It would correspond to one of `SAY_LK_OUTRO_*` (groups 14-21). TODO verify against creature_text.
- No DBM warning or timer: Pain and Suffering (72133), Ice Sphere summon cadence, Shambling Horror Shockwave (72149), Val'kyr Life Siphon (73488, heroic), Vile Spirit activation 15 s after spawn (`:872`), heroic-room spirit bombs / wicked spirits (`:1211-1213`), normal-room Soul Rip (69397) and Destroy Soul deadline.
- Shambling Horror Enrage keys on `SPELL_CAST_START` 72143/72146-72148 (`LichKing.lua:442`). AC casts 72143 non-triggered (`:1825`); the handler only fires if the spell has a cast time (not in script).
- Val'kyr icon / frame keys on `SPELL_SUMMON` 69037 (`LichKing.lua:629`). On 25-man AC casts 74361 (`:1145`) and the actual summon spell comes from that aura's trigger (not in script); verify the summon is logged as 69037.
- Defile GTFO keys on `SPELL_AURA_APPLIED` 72754/73708-73710 (`LichKing.lua:593`); the script only names 72743 and 72756 (`:139-140`), 72754 is not referenced (DBC-triggered, not in script).
- Remorseless Winter GTFO keys on damage IDs 68983/73791-73793 (`LichKing.lua:665`); not referenced in the script (DBC-triggered).
- Val'kyr low-HP warning at <= 55 % heroic (`LichKing.lua:673`) lines up with AC's 50 % drop (`:2466`).
- Phase pre-warns at 73 % / 43 % (`LichKing.lua:678`, `:681`) line up with AC's 70 % / 40 % (`:772`, `:783`).

**Uncertain**
- Cast times of 70372, 69200, 68980, 73654, 72143, 72262 and 73650: not in script. They decide the first Shambling Horror / Raging Spirit / Harvest offsets and the heroic room length.
- Walk time from the tank spot to the centre before Remorseless Winter (`:779`, `:790`): movement-driven. DBM keys on the cast, so only the lead-in is unknown.
- Whether the Shambling Horror can be engaged before the 5 s `StartMovementEvent` (it is `REACT_PASSIVE` until then, `:860-862`); if so the first Enrage comes earlier than 16-19 s after summon.
- Period and summon spell of `SPELL_SUMMON_VALKYR_PERIODIC` 74361 (how many Val'kyrs, over how long): not in script. DBM's wave counter uses a 5 s AntiSpam on the spell name (`LichKing.lua:843`).
- Outro total (DBM 162 s): includes `travelTime` computed at runtime (`:1509`) plus Tirion's walk and jump.
- Exact creature_text strings for groups 0-21 are in the DB, not in the script.
- Number of spirits per Vile Spirits cast and the 10-man skip pattern beyond `:2804`: aura period not in script.

## 5. ICC script differences: upstream AzerothCore vs. the playerbots fork

`diff -r` over `src/server/scripts/Northrend/IcecrownCitadel/` (16 files, 26,855 lines) between upstream `1aea2d10` (2026-12-13) and the playerbots fork `03fe7958` (branch `Playerbot`, 2026-12-04) reports **no difference in any file**.

What this does and does not show:

- The fork does not patch boss scripts. Bot behaviour in ICC comes from the `mod-playerbots` module (its `icc` raid strategy), which acts on the bots and not on the boss AI.
- It says nothing about which AzerothCore commit TheraWoW actually runs, or about private changes. The companion addon's own source states that TheraWoW "is NOT plain upstream mod-playerbots" (`TheraBot/Core/Policy.lua`), though the examples there concern bot commands.
- Shared core code outside the script folder (for example `EventMap`, `SpellMgr` corrections, `spell_dbc` overrides) was not diffed between the two forks. Phase 1 should diff `src/server/game/Spells/SpellInfoCorrections.cpp` and `data/sql` for ICC spell IDs as well.

## 6. Findings from the local installation

### 6.1 Client build

| Item | Finding |
|---|---|
| `Wow.exe` | File version `3, 3, 5, 12340`, product version `Version 3.3`, description "World of Warcraft Retail", PE timestamp 2010-06-25, 7,704,216 bytes, SHA-1 `2921b8bc677d58aa89d9b9277f94c6d1cd3f285c`. The large-address-aware flag is set (PE characteristics `0x123`). I could not compare the hash against a known stock binary offline, so "unmodified apart from the flag" is not confirmed. |
| Launcher | `TheraWoW Launcher.exe` (86.7 MB, 2026-12-05), launcher copy version 1.5.1. Its state folder `.therawow-launcher/` holds a pack manifest that tracks every TheraBot file with size and SHA-256. Only structure and non-secret keys were read. |
| Login screen | `Data/enUS/patch-enUS-4.MPQ` replaces GlueXML (`GlueXML.toc`, `TheraWoW.lua`, `TheraWoW.xml`, `TheraWoWConfig.lua`). `Interface/FrameXML` is not overridden by any patch, so the in-game UI code is stock. |

Not read: `WTF/Config.wtf`, `realmlist.wtf`, `Logs/connection.log`, launcher token or state values. Account folder names are not reproduced here.

### 6.2 Data patches

Stock 3.3.5a archives are present and were only used as a reference. Custom archives, read with a small read-only MPQ reader written for this purpose (Python standard library only, nothing installed):

| Archive | Size (bytes) | Date | Content | DBC files inside |
|---|---|---|---|---|
| `Data/Patch-F.MPQ` | 824,714,812 | 2026-11-06 | Creature and world models, textures, glue art (6,650 files) | `CreatureDisplayInfo`, `CreatureModelData` |
| `Data/Patch-G.MPQ` | 10,047,001 | 2026-11-06 | A few creature models and spell effect models (41 files) | `CreatureDisplayInfo`, `CreatureModelData` |
| `Data/Patch-H.MPQ` | 2,152,697,454 | 2026-11-06 | Character models and textures, item components (40,291 files) | `CharHairGeosets`, `CharSections`, `CharacterFacialHairStyles`, `CreatureDisplayInfoExtra`, `EmotesTextSound`, `HelmetGeosetVisData`, `SpellVisualKitModelAttach` |
| `Data/Patch-S.MPQ` | 2,146,564 | 2026-11-06 | 2,009 blocks, listfile names only one texture | none of the 246 stock DBC names |
| `Data/Patch-T.MPQ` | 418,595,462 | 2026-11-06 | 1,811 blocks, no listfile | none of the 246 stock DBC names |
| `Data/Patch-X.MPQ` | 1,927,590 | 2026-11-06 | 29 blocks, no listfile | none of the 246 stock DBC names |
| `Data/Patch-Z.MPQ` | 426 | 2026-11-17 | One version marker file | none |
| `Data/enUS/patch-enUS-4.MPQ` | 413,557,768 | 2026-11-06 | Login screen art and GlueXML, 23 sound files | none |
| `_Removed by TheraWoW/<date>/Data/enUS/patch-enUS-M.MPQ` | 48,767,934 | removed 4 times, last 2026-12-05 | World map textures | `DungeonMap`, `DungeonMapChunk`, `WorldMapArea`, `WorldMapTransforms` |

Result for the question that matters:

- **No custom archive contains `Spell.dbc`** or any of `SpellDuration`, `SpellCastTimes`, `SpellDifficulty`, `SpellRadius`, `SpellRange`, `SpellIcon`, `Map`, `MapDifficulty`, `DungeonEncounter`. For archives without a listfile this was checked by hashing all 246 stock DBC names against the hash table. The newest `Spell.dbc` the client loads is the stock one from `patch-enUS-3.MPQ` (49,839 records). ICC spells on the client are therefore unchanged. `SpellVisualKitModelAttach` in Patch-H is cosmetic.
- The server can still override spell behaviour on its side (`spell_dbc`, spell scripts, scaling). That never reaches the client and can only be seen in logs.
- `patch-enUS-M.MPQ` is a dungeon map patch of the kind the DBM-Chromiecraft README asks for (range radar in zones without a stock map). **The launcher moved it out of `Data/enUS` four times** (2026-11-17, 11-19, 11-20, 12-05). ICC has stock maps on all eight levels, so the range radar and the arrow work in ICC without it.

The stock DBCs listed in the header table were extracted to `.refs/client-dbc/` so that Phase 1 can validate every spell ID and read cast times and durations offline.

### 6.3 Addons

Present in `Interface/AddOns` at 09:59 on 2026-12-13: AtlasLoot 5.11.04 (7 folders), Cheese 1.0, DragonUI 3.0 (+Options), ElvUI 6.09 (+OptionsUI), Questie-335 9.8.4, Skada 1.8.87 (+SkadaImprovement, SkadaStorage), TellMeWhen, TheraBot 1.3.6, TheraWoWCore 1.0.0, TomTom, plus the stock `Blizzard_*` folders.

- **No `DBM-*` folder exists.** DBM SavedVariables were last written on 2026-12-12 20:48, so DBM was removed after that session.
- **The folder changed while this recon ran, and not through me.** At the start of this recon (about 09:38) it still contained `APIDocumentation`, `WeakAuras`, `WeakAurasArchive`, `WeakAurasModelPaths`, `WeakAurasOptions`, `WeakAurasStopMotion` and `WeakAurasTemplates`. At 09:48 they were gone. All my access was read-only.
- Addons that hook boss mods or combat:
  - Skada hooks `DBM.EndCombat` with a secure hook to close boss segments (`Skada/Core/Core.lua:2449-2451`). The function exists in DBM-Chromiecraft, so this keeps working.
  - TheraBot listens to `COMBAT_LOG_EVENT_UNFILTERED` and filters bot whispers and party chat. It does not touch DBM.
  - ElvUI, TellMeWhen and DragonUI contain no reference to DBM.
  - There is no second boss mod (no BigWigs).

### 6.4 Installed DBM vs. DBM-Chromiecraft

| | Last installed DBM (from SavedVariables) | DBM-Chromiecraft `main` |
|---|---|---|
| `CoreSavedRevision` / `DBM.Revision` | 20260816213747 | 20261204215117 |
| Origin | Identical to the current `Revision` of `Zidras/DBM-Warmane` `main`, so it was that build | `5Buttons/DBM-Chromiecraft` |
| Version string | `10.1.13 alpha` | `10.1.13 alpha` |
| Global option keys | 262 keys | 270 keys; all 262 saved keys exist, none is unknown |

Both are the same DBM generation with the same saved-variable names (`DBM_AllSavedOptions`, `DBT_AllPersistentOptions`, `DBM<Raid>_AllSavedVars`). The existing SavedVariables load in DBM-Chromiecraft without conversion.

### 6.5 DBM settings worth migrating

Compared with the DBM-Chromiecraft defaults, the saved global options differ only in frame positions:

- Info frame: anchor `RIGHT`, x -54.07, y -111.74.
- Range frame: anchor `RIGHT`, x -54.89, y -100.96.
- Bars (`DBT_AllPersistentOptions.Default.DBM`): anchor `TOPRIGHT`, x -223, y -260, scale 0.9, width 183; large bars at `CENTER`, y -120, scale 1.03.

Everything else is default (voice pack VEM, default sounds, no disabled categories). Per-module options exist for Naxxramas, Ulduar, Trial of the Crusader, Onyxia, Eye of Eternity, Chamber of Aspects and the 5-man packs. **There is no `DBM-Icecrown.lua`**, on the account or on any character, so there are no ICC options to migrate.

Recommendation: leave the SavedVariables where they are, and back them up to `_backup/<date>/` before the first deploy as required. No conversion step is needed.

### 6.6 Calibration data

- `WTF/.../SavedVariables/Transcriptor.lua`: does not exist. Transcriptor is not installed.
- `Logs/WoWCombatLog.txt`: does not exist. Combat logging has not been used.
- Transcriptor-WOTLK stores its log in `TranscriptDB` (`## SavedVariables: TranscriptIgnore, TranscriptDB, TranscriptOptions`) and is controlled with `/transcriptor`, `/transcript` or `/ts`. This is the format Phase 4 has to parse.

### 6.7 What the TheraWoW addons expose

**TheraWoWCore 1.0.0** (`Core.lua`, `Launcher.lua`, `Modules/ItemIcons.lua`, `Modules/TransmogTip*.lua`): item icons for custom items and a transmog tooltip line. Slash commands `/therawow`, `/twcore` (status) and `/tmogtip on|off|sync`. `Launcher.lua` is rewritten by the launcher at every start and defines `TheraWoWLauncher = { version, content, started, packs }`. No addon messages, nothing about raids.

**TheraBot 1.3.6** (the companion control addon):

| Topic | Finding |
|---|---|
| Addon message prefix `TheraBotGrp` | Sent by the server to the player (`CHAT_MSG_ADDON`, sender is the player's own name). Body `v1;<i>/<n>;<name>,<name>,...` lists every bot in the current group, split into pieces of 255 bytes. Sent about 5 s after login and on every roster change. Can be requested with the chat command `.twbots`, which the server swallows (`Core/ServerBots.lua`). |
| Addon message prefix `TheraBotVer` | Server tells the client the newest published TheraBot version (`Core/VersionCheck.lua`). |
| Bot commands | Plain chat, not addon messages: whisper to one bot, or party/raid chat for the group, optionally prefixed with `@tank`, `@heal`, `@dps`, `@group<N>` (`Core/Commands.lua`). These are mod-playerbots chat commands (`co`, `nc`, `follow`, `stay`, ...). |
| Raid strategies | The addon toggles named instance strategies in `co`/`nc`: `naxx`, `ulduar`, `icc`, `voa`, `onyxia`, `wotlk-os`, `wotlk-eoe`, `toc` and older raids (`UI/Tabs/Tab_Strategies.lua:459-465`). Its notes say Ruby Sanctum has no bot tactic on this server. |
| Roles | Derived on the client: tank if the unit has Righteous Fury, Defensive Stance, Bear or Dire Bear Form or Frost Presence, otherwise by inspected talents for paladins and warriors (`Core/Roles.lua`). Healer and damage roles are not tracked. |
| Server policy | Bot limit per group 4, VIP 6 (display values). The addon recognizes the server's refusal messages (`Core/Policy.lua`). |
| Slash commands | `/tb`, `/therabot` with sub-commands `hotbar`, `buffs`, `buffscan`, `mark`, `pos`, `log`, `state`, `audit`, `auditbehavior`, `loot`, `totem`, `policy`, `tutorial`. |
| Saved variables | `TheraBot_Settings`, including `bots` (name → true), `botSpec` (name → class, tree, points, tank flag) and `botTypes`. |
| Raid scaling, ICC buff | **Nothing.** No message, variable or command in either addon carries scaling factors, the buff percentage or the difficulty. |
| Realm lock | TheraBot only sends commands when the realm list contains "therawow". Its TOC asks that this is not removed. The journal does not modify TheraBot. |

Reusable for the journal, all through public globals and guarded with `if TheraBot then`:

- `TheraBot_IsBot(name)`, `TheraBot_GetBots()` and `TheraBot.ServerSaysBot(name)`: which raid members are bots.
- `TheraBot.IsTank(name, unit)`: tank detection for bots.
- `TheraBot_Settings.botSpec[name]`: class and talent tree of inspected bots, enough to derive a role per bot ("who should soak", "who can dispel") in the Strategy tab.

Listening to `TheraBotGrp` directly is also possible and would remove the dependency on TheraBot being loaded.

## 7. Open questions and risks

### Questions for you

1. **Tooling.** `php`, `composer`, `lua` and `luacheck` are not installed in this WSL environment. Docker 26.1 is available. Options: (a) you install `php8.2-cli`, `composer`, `lua5.1` and `luacheck` through apt/luarocks, or (b) I run PHP 8.2, PHPUnit and luacheck through Docker images (`php:8.2-cli`, `composer`, a luacheck image), which means pulling images from Docker Hub. I recommend (b) because it leaves the machine unchanged; it needs your approval.
2. **Raid size and difficulty.** Which sizes and difficulties do you run (10N, 10H, 25N, 25H), and with how many characters in the raid? The scripts branch on `Is25ManRaid()`, `IsHeroic()` and `RAID_MODE(...)`. If TheraWoW scales a 10-man instance down to a smaller group, timers stay the same but HP-based phase changes come at different times.
3. **How does TheraWoW scale?** Nothing on the client says whether this is mod-autobalance or a custom module, or whether it changes anything besides health and damage. If you know, or can ask the server team, it removes guesswork. The same goes for the exact AzerothCore commit the server runs.
4. **ICC buff.** On Blizzard realms this is the aura Strength of Wrynn or Hellscream's Warsong. Whether TheraWoW uses those auras or its own mechanism is `TODO verify` in game (`/dump UnitBuff("player", i)`). The journal can only display it if it is an aura.
5. **Your character.** Faction, class and usual role. The Gunship and Saurfang intro differ by faction, and the journal defaults depend on the role.
6. **DBM folders.** DBM and WeakAuras were removed from `Interface/AddOns` today. Is that your cleanup for this project? I ask because the deploy tool will write `DBM-*` folders there, and I want to be sure nothing else is managing that folder at the same time.

### Risks

| Risk | Consequence | Mitigation |
|---|---|---|
| AzerothCore values are scheduling times inside the script, DBM bars are anchored to combat log events. The script fires an event when its timer expires and the boss is not casting; DBM restarts on `SPELL_CAST_START`, `SPELL_CAST_SUCCESS` or an aura event, which can be a cast time later. | Replacing a number without checking the anchor can make a bar worse. Several rows in section 4 differ by exactly such an offset. | Phase 1 records the anchor per timer and adds cast times from the extracted `Spell.dbc`. Phase 4 calibration decides where source and log disagree. |
| Events are skipped while the boss is casting (`UNIT_STATE_CASTING` checks in `UpdateAI`), and ranges such as `10s, 15s` are rolled per cast. | Real intervals can exceed the scripted maximum. | Use DBM variance timers (`NewVarTimer`, `"v10-15"`) for ranged values instead of a single number. |
| Triggered casts may not produce `SPELL_CAST_START`. | Warnings keyed on cast start never fire for those abilities (for example Bone Spike during Bone Storm on heroic, Malleable Goo, Summon Spirit). | Cannot be decided from source. First item for the Transcriptor session. |
| The server may run an older or patched AzerothCore. | Extracted values may not match TheraWoW. | Every extracted value carries its source; observed values from Phase 4 win over source values. |
| `creature_text` was checked against the upstream base SQL plus all 1,211 world updates of 2026. TheraWoW's database may differ. | A yell trigger could still fail. | Transcriptor logs monster yells; the calibration report will list unmatched triggers. |
| The launcher manages files in the game folder and has removed a data patch four times. It tracks TheraBot by manifest. | It has not touched other addon folders so far, but that is an observation, not a guarantee. | `tools/deploy` keeps a backup and a one-command restore, and the README documents re-deploying after a launcher update. |
| Upstream DBM-Chromiecraft changed all ICC modules as recently as 2026-11-05. | Phase 3 edits in the same files will conflict when upstream moves again. | Small, commented edits (`-- AC: file:line`); new behaviour goes into `DBM-Journal`, not into the modules; `CHANGES-THERAWOW.md` lists every touched line. |
| No calibration data exists yet. | Phase 3 corrections rest on source reading alone until you have recorded logs. | Mark source-only corrections in `reports/timer-diff-icc.md`; revisit after the first logs. |
| Focus mode writes into `mod.Options`, which is the saved table. | A crash or forced quit while Focus mode is on could leave options switched off. | Keep the user's values in a snapshot inside the journal's SavedVariables and restore on load (see 2.4). |
