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
 */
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
        ],
        [
            'key' => 'lady_deathwhisper', 'journal' => 'Deathwhisper', 'name' => 'Lady Deathwhisper',
            'npcId' => 36855, 'order' => 2,
            'files' => ['boss_lady_deathwhisper.cpp'],
            'dbm' => 'TheLowerSpire/Deathwhisper.lua',
        ],
        [
            'key' => 'gunship_battle', 'journal' => 'GunshipBattle', 'name' => 'Icecrown Gunship Battle',
            // Horde raids fight The Skybreaker (Muradin), Alliance raids Orgrim's Hammer (Saurfang).
            'npcId' => 37540, 'npcIds' => [37540, 37215, 36948, 36939], 'order' => 3,
            'files' => ['boss_icecrown_gunship_battle.cpp'],
            'main' => ['npc_gunshipAI', 'npc_muradin_bronzebeard_igbAI', 'npc_high_overlord_saurfang_igbAI'],
            'dbm' => 'TheLowerSpire/GunshipBattle.lua',
        ],
        [
            'key' => 'deathbringer_saurfang', 'journal' => 'Deathbringer', 'name' => 'Deathbringer Saurfang',
            'npcId' => 37813, 'order' => 4,
            'files' => ['boss_deathbringer_saurfang.cpp'],
            'dbm' => 'TheLowerSpire/Deathbringer.lua',
        ],
        [
            'key' => 'festergut', 'journal' => 'Festergut', 'name' => 'Festergut',
            'npcId' => 36626, 'order' => 5,
            'files' => ['boss_festergut.cpp'],
            'dbm' => 'ThePlagueworks/Festergut.lua',
        ],
        [
            'key' => 'rotface', 'journal' => 'Rotface', 'name' => 'Rotface',
            'npcId' => 36627, 'order' => 6,
            'files' => ['boss_rotface.cpp'],
            'dbm' => 'ThePlagueworks/Rotface.lua',
        ],
        [
            'key' => 'professor_putricide', 'journal' => 'Putricide', 'name' => 'Professor Putricide',
            'npcId' => 36678, 'order' => 7,
            'files' => ['boss_professor_putricide.cpp'],
            'dbm' => 'ThePlagueworks/Putricide.lua',
        ],
        [
            'key' => 'blood_prince_council', 'journal' => 'BPCouncil', 'name' => 'Blood Prince Council',
            'npcId' => 37970, 'npcIds' => [37970, 37972, 37973], 'order' => 8,
            'files' => ['boss_blood_prince_council.cpp'],
            'dbm' => 'TheCrimsonHall/BPCouncil.lua',
        ],
        [
            'key' => 'blood_queen_lanathel', 'journal' => 'Lanathel', 'name' => "Blood-Queen Lana'thel",
            'npcId' => 37955, 'order' => 9,
            'files' => ['boss_blood_queen_lana_thel.cpp'],
            'dbm' => 'TheCrimsonHall/Lanathel.lua',
        ],
        [
            'key' => 'valithria_dreamwalker', 'journal' => 'Valithria', 'name' => 'Valithria Dreamwalker',
            'npcId' => 36789, 'order' => 10,
            'files' => ['boss_valithria_dreamwalker.cpp'],
            // The encounter is driven by the combat trigger and the Lich King controller that spawns the adds.
            'main' => ['boss_valithria_dreamwalkerAI', 'npc_green_dragon_combat_triggerAI', 'npc_the_lich_king_controllerAI'],
            'dbm' => 'FrostwingHalls/Valithria.lua',
        ],
        [
            'key' => 'sindragosa', 'journal' => 'Sindragosa', 'name' => 'Sindragosa',
            'npcId' => 36853, 'order' => 11,
            'files' => ['boss_sindragosa.cpp'],
            'dbm' => 'FrostwingHalls/Sindragosa.lua',
        ],
        [
            'key' => 'the_lich_king', 'journal' => 'LichKing', 'name' => 'The Lich King',
            'npcId' => 36597, 'order' => 12,
            'files' => ['boss_the_lich_king.cpp'],
            'dbm' => 'TheFrozenThrone/LichKing.lua',
        ],
    ],
];
