<?php

declare(strict_types=1);

/** Trial of the Crusader. See icc.php for the meaning of the keys. */
$perAdd = 'Cast by each add on its own clock; several are alive at once, so there is no single timer to show.';
return [
    'key' => 'toc',
    'name' => 'Trial of the Crusader',
    'luaKey' => 'TrialOfTheCrusader',
    'mapId' => 649,
    // GetRealZoneText() inside the raid (enUS) and the position in the journal's raid list
    'zone' => 'Trial of the Crusader',
    'order' => 10,
    'scriptDir' => 'src/server/scripts/Northrend/CrusadersColiseum/TrialOfTheCrusader',
    'sharedHeaders' => ['trial_of_the_crusader.h'],
    'dbmDir' => 'DBM-Coliseum',
    'bosses' => [
        [
            'key' => 'northrend_beasts', 'journal' => 'NorthrendBeasts', 'name' => 'Northrend Beasts',
            'npcId' => 34796, 'npcIds' => [34796, 35144, 34799, 34797], 'order' => 1,
            'files' => ['boss_northrend_beasts.cpp'],
            'dbm' => 'NorthrendBeasts.lua',

            // EVENT_SPELL_FEROCIOUS_BUTT (Icehowl's tank stun, 14-17 s) is left open on purpose: upstream has no timer and nobody decided yet.
            'triage' => [
                'EVENT_PICK_SNOBOLD_TARGET' => ['tracked', 'NorthrendBeasts.lua: timerRisingAnger (keyed on Rising Anger 66636, which the Snobold throw applies).'],
                'task@702' => ['none', 'Enrage of the surviving worm when the other one dies; DBM announces it (warnEnrageWorm).'],
                'EVENT_CHURN_GROUND' => ['tracked', 'Step of the worm cycle; NorthrendBeasts.lua follows the Submerge and Emerge casts (timerSubmerge, timerEmerge).'],
                'EVENT_EMERGED' => ['tracked', 'Step of the worm cycle; NorthrendBeasts.lua follows the Submerge and Emerge casts (timerSubmerge, timerEmerge).'],
                'EVENT_ROAR' => ['tracked', 'Step of the Massive Crash sequence; covered by timerNextCrash and the charge warnings.'],
                'EVENT_JUMP_BACK' => ['tracked', 'Step of the Massive Crash sequence; covered by timerNextCrash and the charge warnings.'],
                'npc_snobold_vassalAI::*' => ['none', $perAdd . ' DBM announces Fire Bomb.'],
            ],
        ],
        [
            'key' => 'lord_jaraxxus', 'journal' => 'Jaraxxus', 'name' => 'Lord Jaraxxus',
            'npcId' => 34780, 'order' => 2,
            'files' => ['boss_lord_jaraxxus.cpp'],
            'dbm' => 'Jaraxxus.lua',

            'triage' => [
                'npc_fel_infernal::*' => ['none', $perAdd],
                'npc_mistress_of_pain::*' => ['none', $perAdd],
            ],
        ],
        [
            'key' => 'faction_champions', 'journal' => 'Champions', 'name' => 'Faction Champions',
            // Any of 28 champions; the journal is keyed on the first Horde one a Horde raid can meet.
            'npcId' => 34458, 'order' => 3,
            'files' => ['boss_faction_champions.cpp'],
            'main' => [
                'boss_faction_championsAI', 'npc_toc_druidAI', 'npc_toc_shamanAI', 'npc_toc_paladinAI', 'npc_toc_priestAI',
                'npc_toc_shadow_priestAI', 'npc_toc_warlockAI', 'npc_toc_mageAI', 'npc_toc_hunterAI', 'npc_toc_boomkinAI',
                'npc_toc_warriorAI', 'npc_toc_dkAI', 'npc_toc_rogueAI', 'npc_toc_enh_shamanAI', 'npc_toc_retro_paladinAI',
            ],
            'dbm' => 'Champions.lua',

            'triage' => [
                '*' => ['none', 'Part of a champion rotation. The script gives minimum gaps, the champion AI decides when to cast; DBM announces the casts that matter and keeps timers for a few long cooldowns only.'],
            ],
            'unparsed' => [
                'DelayEventsToMax(delay, gcd)' => 'Global cooldown helper of the champion AIs; no ability timing.',
            ],
        ],
        [
            'key' => 'twin_valkyr', 'journal' => 'ValkTwins', 'name' => "Twin Val'kyr",
            'npcId' => 34497, 'npcIds' => [34497, 34496], 'order' => 4,
            'files' => ['boss_twin_valkyr.cpp'],
            'dbm' => 'Twins.lua',

            'triage' => [
                'EVENT_BERSERK' => ['tracked', 'Twins.lua: enrageTimer, 6 min heroic / 8 min normal.'],
                'EVENT_BULLET_BURST' => ['none', 'Refills the orbs every 45-100 s; nothing to react to.'],
                'task@224' => ['none', 'Helper aura for the achievement, applied on pull.'],
            ],
            'unparsed' => [
                'events.Repeat(Milliseconds(cooldown))' => 'Retry of Touch while its spell category is still on cooldown; the regular repeat (45 s) is compared above.',
            ],
        ],
        [
            'key' => 'anubarak', 'journal' => "Anub'arak_Coliseum", 'name' => "Anub'arak",
            'npcId' => 34564, 'order' => 5,
            'files' => ['boss_anubarak_trial.cpp'],
            'dbm' => "Anub'arak.lua",

            'triage' => [
                'EVENT_EMERGE' => ['tracked', "Anub'arak.lua: timerEmerge, started when he burrows."],
                'EVENT_SUBMERGED' => ['tracked', "Anub'arak.lua: timerSubmerge counts down to the burrow that this step completes."],
                'EVENT_SPELL_PENETRATING_COLD' => ['note', 'Not a real mismatch: the script has two repeat values (18-21 s while burrowed, 18-26 s otherwise) and the module uses both.'],
                'npc_anubarak_spike::*' => ['none', 'Internal steps of the pursuing spike; DBM announces its target (warnPursue, specWarnPursue).'],
            ],
        ],
    ],
];
