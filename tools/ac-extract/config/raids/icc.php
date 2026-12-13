<?php

declare(strict_types=1);

/**
 * Icecrown Citadel.
 *
 * key      file name of the extract (data/ac/icc/<key>.json)
 * journal  key used in the journal data; equal to the DBM mod name so the
 *          addon can find the matching DBM module
 * npcId    creature the journal is keyed on; npcIds lists all creatures that
 *          count as "the boss" for bosses that are more than one unit
 * main     AI classes whose events make up the encounter. Default: every AI
 *          class registered for one of npcIds.
 * triage   manual verdicts for rows the timer diff reports as "DBM missing":
 *          "<class>::<EVENT>", "<EVENT>", "<class>::*" or "*" (every row of
 *          the boss) => [kind, reason]; the most specific key wins.
 *          tracked  DBM follows the ability through another timer or event
 *          none     deliberately no timer
 *          note     only adds the reason to the row, whatever its verdict
 * unparsed part of the source text of an "Unparsed" entry => what a manual
 *          look at the script found
 */
$filler = 'Filler cast every few seconds; a bar would only be noise.';
$roleplay = 'Roleplay before or after the fight.';
$perAdd = 'Cast by each add on its own clock; several are alive at once, so there is no single timer to show.';
$movement = 'Depends on a distance at runtime (movement); not a gameplay timer.';

return [
    'key' => 'icc',
    'name' => 'Icecrown Citadel',
    'luaKey' => 'IcecrownCitadel',
    'mapId' => 631,
    // GetRealZoneText() inside the raid (enUS) and the position in the journal's raid list
    'zone' => 'Icecrown Citadel',
    'order' => 20,
    'scriptDir' => 'src/server/scripts/Northrend/IcecrownCitadel',
    'sharedHeaders' => ['icecrown_citadel.h'],
    'dbmDir' => 'DBM-Icecrown',
    'bosses' => [
        [
            'key' => 'lord_marrowgar', 'journal' => 'LordMarrowgar', 'name' => 'Lord Marrowgar',
            'npcId' => 36612, 'order' => 1,
            'files' => ['boss_lord_marrowgar.cpp'],
            'dbm' => 'TheLowerSpire/LordMarrowgar.lua',

            'triage' => [
                'EVENT_SPELL_COLDFLAME' => ['none', "Cast every 5 s outside Bone Storm. DBM warns the player who stands in it (specWarnColdflame)."],
                'npc_coldflameAI::*' => ['none', 'Movement tick of the flame line, not an ability.'],
            ],
        ],
        [
            'key' => 'lady_deathwhisper', 'journal' => 'Deathwhisper', 'name' => 'Lady Deathwhisper',
            'npcId' => 36855, 'order' => 2,
            'files' => ['boss_lady_deathwhisper.cpp'],
            'dbm' => 'TheLowerSpire/Deathwhisper.lua',

            'triage' => [
                'EVENT_SPELL_SHADOW_BOLT' => ['none', $filler],
                'EVENT_EMPOWER_CULTIST' => ['none', 'Needs a living cultist and has an 18-25 s window. DBM announces the cast (warnDarkTransformation, warnDarkEmpowerment) and marks the add.'],
                'npc_cult_fanaticAI::*' => ['none', $perAdd],
                'npc_cult_adherentAI::*' => ['none', $perAdd],
                'npc_darnavanAI::*' => ['none', 'Darnavan only appears for the mind control achievement on 25 man.'],
            ],
            'unparsed' => [
                'SAY_DARK_TRANSFORMATION : SAY_DARK_EMPOWERMENT' => 'Only picks the yell that goes with EVENT_EMPOWER_CULTIST; no timing.',
            ],
        ],
        [
            'key' => 'gunship_battle', 'journal' => 'GunshipBattle', 'name' => 'Icecrown Gunship Battle',
            // Horde raids fight The Skybreaker (Muradin), Alliance raids Orgrim's Hammer (Saurfang).
            'npcId' => 37540, 'npcIds' => [37540, 37215, 36948, 36939], 'order' => 3,
            'files' => ['boss_icecrown_gunship_battle.cpp'],
            'main' => ['npc_gunshipAI', 'npc_muradin_bronzebeard_igbAI', 'npc_high_overlord_saurfang_igbAI'],
            'dbm' => 'TheLowerSpire/GunshipBattle.lua',

            'triage' => [
                'EVENT_CLEAVE' => ['none', $filler],
                'npc_gunship_boarding_leaderAI::*' => ['none', 'Boarding party leader; DBM announces Bladestorm and Wounding Strike.'],
            ],
            'unparsed' => [
                'nextExperienceEventTime' => 'Steps of the crew buff (Experienced, Veteran, Elite). DBM announces the buffs from the combat log.',
                'ExperiencedTimes[0]' => 'Steps of the crew buff (Experienced, Veteran, Elite). DBM announces the buffs from the combat log.',
                '_firstMageCooldown' => 'First mage no earlier than 45 s after the commander was created: a wall-clock time, not relative to the pull. GunshipBattle.lua corrects timerBelowZeroCD from the mage yell instead.',
                'Index - SLOT_MARINE_1' => 'Staggers the boarding marines by 3 s each; no gameplay timer.',
                'AI()->Talk(textId)' => 'Text only; no timing.',
            ],
        ],
        [
            'key' => 'deathbringer_saurfang', 'journal' => 'Deathbringer', 'name' => 'Deathbringer Saurfang',
            'npcId' => 37813, 'order' => 4,
            'files' => ['boss_deathbringer_saurfang.cpp'],
            'dbm' => 'TheLowerSpire/Deathbringer.lua',

            'triage' => [
                'npc_high_overlord_saurfangAI::*' => ['none', $roleplay],
                'npc_muradin_bronzebeard_iccAI::*' => ['none', $roleplay],
            ],
            'unparsed' => [
                'WalkTimeTo(' => 'Outro: walking time to the corpse. ' . $movement,
            ],
        ],
        [
            'key' => 'festergut', 'journal' => 'Festergut', 'name' => 'Festergut',
            'npcId' => 36626, 'order' => 5,
            'files' => ['boss_festergut.cpp'],
            'dbm' => 'ThePlagueworks/Festergut.lua',

            'triage' => [
                'npc_stinky_iccAI::EVENT_DECIMATE' => ['tracked', 'DBM-Icecrown/Trash.lua: timerDecimate, 20-25 s.'],
                'npc_stinky_iccAI::EVENT_MORTAL_WOUND' => ['none', $filler],
            ],
        ],
        [
            'key' => 'rotface', 'journal' => 'Rotface', 'name' => 'Rotface',
            'npcId' => 36627, 'order' => 6,
            'files' => ['boss_rotface.cpp'],
            'dbm' => 'ThePlagueworks/Rotface.lua',

            'triage' => [
                'npc_precious_iccAI::EVENT_DECIMATE' => ['tracked', 'DBM-Icecrown/Trash.lua: timerDecimate, 20-25 s.'],
                'npc_precious_iccAI::EVENT_SUMMON_ZOMBIES' => ['tracked', 'DBM-Icecrown/Trash.lua: timerZombies, 20-25 s.'],
                'npc_precious_iccAI::EVENT_MORTAL_WOUND' => ['none', $filler],
            ],
        ],
        [
            'key' => 'professor_putricide', 'journal' => 'Putricide', 'name' => 'Professor Putricide',
            'npcId' => 36678, 'order' => 7,
            'files' => ['boss_professor_putricide.cpp'],
            'dbm' => 'ThePlagueworks/Putricide.lua',

            'triage' => [
                'EVENT_GO_TO_TABLE' => ['none', 'Step of the phase change: 2.5 s after Tear Gas he walks to the table. DBM announces Tear Gas.'],
                'EVENT_TABLE_DRINK_STUFF' => ['tracked', 'Putricide.lua starts timerNextPhase on the cast start of Create Concoction / Guzzle Potions.'],
                'EVENT_RESUME_ATTACK' => ['tracked', 'Putricide.lua: timerReengage 5.5 s / 8.5 s, started on the transition yell.'],
            ],
            'unparsed' => [
                'CalcCastTime() + 2250' => 'Cast time of Create Concoction / Guzzle Potions (Spell.dbc: 4 s normal, 30 s heroic, Guzzle Potions 20 s on 25 heroic) + 2.25 s; Putricide.lua uses the same cast times for timerNextPhase. The walk to the table before the cast has no fixed length, so the abilities that ChangePhase delays by 24 s (+25 s heroic) cannot be pinned from the script: left for calibration.',
            ],
        ],
        [
            'key' => 'blood_prince_council', 'journal' => 'BPCouncil', 'name' => 'Blood Prince Council',
            'npcId' => 37970, 'npcIds' => [37970, 37972, 37973], 'order' => 8,
            'files' => ['boss_blood_prince_council.cpp'],
            'dbm' => 'TheCrimsonHall/BPCouncil.lua',

            'triage' => [
                'EVENT_KINETIC_BOMB' => ['note', 'Not a real mismatch: BPCouncil.lua restarts the timer with 20.5 s (25 man) or 30.5 s (10 man) at runtime (L325); the comparison only sees the default.'],
            ],
        ],
        [
            'key' => 'blood_queen_lanathel', 'journal' => 'Lanathel', 'name' => "Blood-Queen Lana'thel",
            'npcId' => 37955, 'order' => 9,
            'files' => ['boss_blood_queen_lana_thel.cpp'],
            'dbm' => 'TheCrimsonHall/Lanathel.lua',

            'triage' => [
                'EVENT_BLOOD_MIRROR' => ['none', 'Re-links the tank to the nearest player every 2.5 s. DBM announces the linked player (warnBloodMirror).'],
            ],
        ],
        [
            'key' => 'valithria_dreamwalker', 'journal' => 'Valithria', 'name' => 'Valithria Dreamwalker',
            'npcId' => 36789, 'order' => 10,
            'files' => ['boss_valithria_dreamwalker.cpp'],
            // The encounter is driven by the combat trigger and the Lich King controller that spawns the adds.
            'main' => ['boss_valithria_dreamwalkerAI', 'npc_green_dragon_combat_triggerAI', 'npc_the_lich_king_controllerAI'],
            'dbm' => 'FrostwingHalls/Valithria.lua',

            'triage' => [
                'EVENT_DREAM_PORTAL' => ['tracked', 'Valithria.lua: timerNextPortal (45 s, shown as a cooldown; AC 45-48 s). It is keyed on Summon Nightmare Portal (72483), so the comparison lists it under "DBM only".'],
                'EVENT_DREAM_SLIP' => ['none', 'End of the fight once she is healed up; nothing to time.'],
                'EVENT_GLUTTONOUS_ABOMINATION_SUMMONER' => ['tracked', 'Valithria.lua: timerAbom. The event only starts the periodic "Summon Timer" aura; the wave cadence is in the aura script, not in this schedule.'],
                'EVENT_SUPPRESSER_SUMMONER' => ['tracked', 'Valithria.lua: timerSuppressers. The event only starts the periodic "Summon Timer" aura; the wave cadence is in the aura script, not in this schedule.'],
                'EVENT_BLISTERING_ZOMBIE_SUMMONER' => ['none', 'DBM has no wave timer for zombies. The event only starts the periodic "Summon Timer" aura, whose cadence is not part of this schedule.'],
                'EVENT_RISEN_ARCHMAGE_SUMMONER' => ['none', 'DBM has no wave timer for archmages. The event only starts the periodic "Summon Timer" aura, whose cadence is not part of this schedule.'],
                'npc_risen_archmageAI::*' => ['none', $perAdd],
                'npc_blazing_skeletonAI::*' => ['none', $perAdd],
                'npc_gluttonous_abominationAI::*' => ['none', $perAdd],
                'npc_valithria_cloudAI::*' => ['none', 'Dream cloud bursting when a player touches it; not an ability.'],
            ],
        ],
        [
            'key' => 'sindragosa', 'journal' => 'Sindragosa', 'name' => 'Sindragosa',
            'npcId' => 36853, 'order' => 11,
            'files' => ['boss_sindragosa.cpp'],
            'dbm' => 'FrostwingHalls/Sindragosa.lua',

            'triage' => [
                'EVENT_CLEAVE' => ['none', $filler],
                'EVENT_ICY_GRIP' => ['tracked', 'Sindragosa.lua: timerNextBlisteringCold is started with the Icy Grip values (33.5 s, 66-71 s, 35-40 s after landing).'],
                'EVENT_BLISTERING_COLD' => ['note', 'Not a real mismatch: Blistering Cold follows Icy Grip by 1 s and the DBM timer counts down to the grip.'],
                'npc_rimefangAI::EVENT_FROST_BREATH_RIMEFANG' => ['note', 'Not a real mismatch: matched by name only. This is the breath of the trash drake Rimefang; timerNextFrostBreath belongs to Sindragosa.'],
                'npc_spinestalkerAI::*' => ['none', 'Trash drake before the boss.'],
                'npc_rimefangAI::*' => ['none', 'Trash drake before the boss.'],
                'npc_sindragosa_trashAI::*' => ['none', 'Trash before the boss.'],
            ],
            'unparsed' => [
                'FrostwyrmLandEvent' => 'Landing after the intro flight. ' . $movement,
                'moveTime) + urand' => "Rimefang's (trash) air phase. " . $movement,
                'EVENT_ICY_BLAST_CAST, Milliseconds' => "Rimefang's (trash) air phase. " . $movement,
            ],
        ],
        [
            'key' => 'the_lich_king', 'journal' => 'LichKing', 'name' => 'The Lich King',
            'npcId' => 36597, 'order' => 12,
            'files' => ['boss_the_lich_king.cpp'],
            'dbm' => 'TheFrozenThrone/LichKing.lua',

            'triage' => [
                'EVENT_QUAKE' => ['tracked', 'LichKing.lua: timerPhaseTransition, 62.5 s.'],
                'EVENT_QUAKE_2' => ['tracked', 'LichKing.lua: timerPhaseTransition, 62.5 s.'],
                'EVENT_PAIN_AND_SUFFERING' => ['none', $filler],
                'EVENT_SUMMON_ICE_SPHERE' => ['none', 'Every 7.5 s during the transitions. DBM announces the target (warnIceSpheresTarget, specWarnIceSpheresYou).'],
                'EVENT_HARVEST_SOULS' => ['tracked', 'LichKing.lua: timerHarvestSoulCD (keyed on Harvest Soul 68980): 14 s into phase 3, then restarted when the raid leaves Frostmourne.'],
                'EVENT_FROSTMOURNE_HEROIC' => ['tracked', 'Follows Harvest Souls by 6 s; covered by timerHarvestSoulCD.'],
                'npc_tirion_fordringAI::*' => ['none', $roleplay],
                'npc_terenas_menethilAI::*' => ['none', 'Scripted sequence inside Frostmourne. DBM announces Restore Soul and shows its cast (timerRestoreSoul).'],
                'npc_shambling_horror_iccAI::*' => ['none', 'Cast by each horror on its own clock. DBM announces Shockwave.'],
                'npc_valkyr_shadowguardAI::*' => ['none', "Internal steps of a Val'kyr (pick a target, carry, siphon); the wave itself has timerSummonValkyr."],
            ],
            'unparsed' => [
                'EVENT_DEFILE, t +' => "Defile is held back until 4 s (10 man) / 5 s (25 man) after a Val'kyr wave that is due within 3.5 s. LichKing.lua moves timerDefileCD when the wave appears (ValkyrWave) and timerSummonValkyr when Defile is cast.",
                'travelTime' => 'Outro. ' . $movement,
            ],
        ],
    ],
];
