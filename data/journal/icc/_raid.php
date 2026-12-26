<?php

// Raid-wide journal data for Icecrown Citadel. The per-boss files add their
// own 'group' notes; the journal shows both on its Group tab.
//
// The setup follows how the ICC logic of mod-playerbots splits the work by
// role (src/Ai/Raid/ICC in mod-playerbots, read on 2026-12-26): it needs a
// main tank, one assist tank, healers and at least one ranged damage dealer.
// Class suggestions follow the usual strengths of the classes in patch 3.3.5
// and the utility they bring to single fights. They are general advice, not
// read from any source code.
//
// 'slots' is the five-player core. The journal puts the player into the first
// slot of their current role and shows the 'you' text there; every other slot
// shows 'bot', or the variant of 'bot' for the player's role. A boss can swap
// a slot for one of 'swaps' ('setup' in its group notes, optionally only for
// one raid size with 'setupSize').

return [
    'group' => [
        'intro' => 'Suggested setup for a small bot group in the 10-player versions. The bots\' own ICC logic hands out jobs by role, so the five core slots cover every role it expects. You fill the slot of your current role, bots fill the rest; the fight notes above name the classes that help most in this fight.',
        'base' => 5,
        'slots' => [
            [
                'id' => 'mt', 'role' => 'tank', 'name' => 'Main tank',
                'you' => 'you. Mark yourself with /mt so the bots know who holds the boss.',
                'bot' => 'any tank class. Death knights and paladins bring the most self-healing and cooldowns, a bear druid the largest health pool, a warrior strong cooldowns. Mark it with /mt.',
            ],
            [
                'id' => 'ot', 'role' => 'tank', 'name' => 'Second tank',
                'bot' => 'any tank class. A death knight (Death Grip) or paladin (Avenger\'s Shield) picks up adds at range, which helps on Rotface, Putricide and the Lich King.',
            ],
            [
                'id' => 'healer', 'role' => 'healer', 'name' => 'Healer',
                'you' => 'you. With five players you are the only healer, so a second healer is the first player worth adding.',
                'bot' => 'a Discipline priest is the safest single healer: shields soften both tank and raid damage, and priests remove diseases. A restoration shaman also works well and adds Bloodlust or Heroism, Mana Tide and Chain Heal.',
            ],
            [
                'id' => 'melee', 'role' => 'melee', 'name' => 'Melee damage',
                'you' => 'you. If you play a death knight, stay out of Frost Presence: in it the bots, and this journal, count you as a tank.',
                'bot' => 'a death knight, warrior or retribution paladin; a rogue or enhancement shaman works too. A retribution paladin also keeps a lone healer\'s mana up (Replenishment) and brings Blessings.',
            ],
            [
                'id' => 'ranged', 'role' => 'ranged', 'name' => 'Ranged damage',
                'you' => 'you. Kinetic Bombs, ice spheres and the gunship riflemen are your jobs; the bots expect a ranged player there.',
                'bot' => 'a warlock or mage for raw damage, a hunter for slowing and kiting adds plus Misdirection, a shadow priest for Replenishment (healer mana) and Vampiric Embrace.',
            ],
        ],
        // Bosses can put one of these into a core slot ('setup' in their group notes).
        'swaps' => [
            'damage' => [
                'role' => 'ranged', 'name' => 'Extra damage (no second tank needed)',
                'bot' => 'a second damage dealer, preferably ranged; the fight notes name the class that helps most here.',
            ],
            'healer2' => [
                'role' => 'healer', 'name' => 'Second healer (instead of the second tank)',
                'bot' => 'a restoration druid if you can: the bots always keep a druid healer outside for the raid, so the other healer takes the portals. Otherwise a priest or holy paladin.',
            ],
        ],
        'sizes' => [
            6 => [
                'Add a second healer of a different type than the first: a raid healer (restoration druid or shaman) next to a tank healer (holy paladin or Discipline priest). It matters most on Valithria, Putricide, Sindragosa and the Lich King.',
            ],
            7 => [
                'Add a second ranged damage dealer, ideally a hunter or mage for their slows: more hands for Kinetic Bombs, Blood Beasts, ice spheres, Val\'kyr and the gunship riflemen.',
            ],
        ],
        'notes' => [
            'Mark your main tank: target it and type /mt (or use the raid window). Without a mark the bots treat the first living tank in group order as main tank, which can put the wrong tank on the boss.',
            'Who does what, as the bots see it: the second tank drives the abomination on Putricide, tanks Keleseth and holds the boarding parties on your deck. Ranged damage dealers take Kinetic Bombs, ice spheres and the gunship riflemen. Healers take Valithria\'s portals.',
            'Class picks follow the usual strengths of the classes in this patch and what they bring to single fights. Gear, and how well the bots play a class, matter more than small differences.',
            'Without a shaman, nobody brings Bloodlust or Heroism. In a group this small it is one of the strongest cooldowns you can have.',
            'mod-autobalance scales health and damage to the size of your group, not the number of players an ability picks: two Gas Spores or two Frost Beacons still go out, which is two of your five.',
            'The 25-player versions pick even more players (three spore carriers instead of two, five Blood Beasts instead of two). With five to seven players they are much harder than the 10-player versions.',
        ],
    ],
];
