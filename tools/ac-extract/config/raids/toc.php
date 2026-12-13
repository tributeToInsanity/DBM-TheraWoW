<?php

declare(strict_types=1);

/** Trial of the Crusader. See icc.php for the meaning of the keys. */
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
        ],
        [
            'key' => 'lord_jaraxxus', 'journal' => 'Jaraxxus', 'name' => 'Lord Jaraxxus',
            'npcId' => 34780, 'order' => 2,
            'files' => ['boss_lord_jaraxxus.cpp'],
            'dbm' => 'Jaraxxus.lua',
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
        ],
        [
            'key' => 'twin_valkyr', 'journal' => 'ValkTwins', 'name' => "Twin Val'kyr",
            'npcId' => 34497, 'npcIds' => [34497, 34496], 'order' => 4,
            'files' => ['boss_twin_valkyr.cpp'],
            'dbm' => 'Twins.lua',
        ],
        [
            'key' => 'anubarak', 'journal' => "Anub'arak_Coliseum", 'name' => "Anub'arak",
            'npcId' => 34564, 'order' => 5,
            'files' => ['boss_anubarak_trial.cpp'],
            'dbm' => "Anub'arak.lua",
        ],
    ],
];
