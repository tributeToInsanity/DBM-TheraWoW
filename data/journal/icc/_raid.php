<?php

// Raid-wide journal data for Icecrown Citadel. The per-boss files add their
// own 'group' notes; the journal shows both on its Group tab.
//
// The setup follows how the ICC logic of mod-playerbots splits the work by
// role (src/Ai/Raid/ICC in mod-playerbots, read on 2026-12-26): it needs a
// main tank, one assist tank, healers and at least one ranged damage dealer.

return [
    'group' => [
        'intro' => 'Suggested setup for a small bot group in the 10-player versions. The bots\' own ICC logic hands out jobs by role, so the first five slots cover every role it expects.',
        'sizes' => [
            5 => [
                'Main tank: your feral druid in bear form.',
                'Second tank: a death knight (Blood, or any spec in Frost Presence) or another tank class.',
                'Healer: a restoration shaman (Bloodlust, Chain Heal, removes diseases and curses). A holy paladin also works.',
                'Melee damage: your retribution paladin.',
                'Ranged damage: a hunter, mage, warlock or shadow priest.',
            ],
            6 => [
                'Add a second healer: a Discipline or Holy priest, or a holy paladin. It matters most on Valithria, Putricide, Sindragosa and the Lich King.',
            ],
            7 => [
                'Add a second ranged damage dealer: more hands for Kinetic Bombs, Blood Beasts, ice spheres, Val\'kyr and the enemy riflemen on the gunship.',
            ],
        ],
        'notes' => [
            'Mark your main tank: target it and type /mt (or use the raid window). Without a mark the bots treat the first living tank in group order as main tank, which can put the wrong tank on the boss.',
            'Who does what, as the bots see it: the second tank drives the abomination on Putricide, tanks Keleseth and holds the boarding parties on your deck. Ranged damage dealers take Kinetic Bombs, ice spheres and the gunship riflemen. Healers take Valithria\'s portals.',
            'mod-autobalance scales health and damage to the size of your group, not the number of players an ability picks: two Gas Spores or two Frost Beacons still go out, which is two of your five.',
            'The 25-player versions pick even more players (three spore carriers instead of two, five Blood Beasts instead of two). With five to seven players they are much harder than the 10-player versions.',
        ],
    ],
];
