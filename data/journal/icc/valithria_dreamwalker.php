<?php

return [
    'summary' => 'A healing encounter: Valithria starts at 50 % and has to be healed to full while waves of adds attack the raid. Healers use the dream portals to stack a healing buff; everyone else kills adds in the right order.',
    'phases' => [
        [
            'name' => 'Healing Valithria',
            'trigger' => 'Attack one of the adds, or heal her',
            'abilities' => [
                [
                    'spell' => 71305, 'name' => 'Dream Portals', 'roles' => ['healer'], 'important' => true,
                    'text' => 'Three portal markers appear (eight on 25-player) and open 15 s later. A healer who clicks one flies in the dream for a short time and collects the clouds there.',
                    'heroic' => 'The portals are Nightmare Portals; the clouds also hurt whoever collects them.',
                    'timer' => ['event' => 'EVENT_DREAM_PORTAL', 'first' => 320],
                ],
                [
                    'spell' => 70873, 'roles' => ['healer'], 'important' => true,
                    'text' => 'Each cloud gives a stack: more healing done and mana back, for 40 s. Use every portal round so the stacks never run out.',
                ],
                [
                    'spell' => 70588, 'name' => 'Suppresser', 'roles' => ['melee', 'ranged'], 'important' => true,
                    'text' => 'Small adds that run to Valithria and channel a healing reduction on her. They do not attack players. Kill them fast, six spawn at a time.',
                    'timer' => ['event' => 'EVENT_SUPPRESSER_SUMMONER', 'first' => 595, 'cd' => false, 'note' => 'first wave; later waves come faster and faster'],
                ],
                [
                    'spell' => 69325, 'name' => 'Blazing Skeleton', 'important' => true,
                    'text' => 'Casts Fireball at its target and Lay Waste, 12 s of fire damage to the whole raid. Top kill priority as soon as one spawns.',
                    'timer' => ['event' => 'EVENT_BLAZING_SKELETON_SUMMONER', 'first' => 598, 'cd' => false, 'note' => 'first one; later ones come faster and faster'],
                ],
                [
                    'spell' => 70759, 'name' => 'Risen Archmage', 'roles' => ['melee', 'ranged'], 'important' => true,
                    'text' => 'Frostbolt Volley (2 s cast, interrupt it), Mana Void (a zone that burns mana, move out) and Column of Frost (marked spot that erupts after 2 s and throws players into the air).',
                    'timer' => ['event' => 'EVENT_RISEN_ARCHMAGE_SUMMONER', 'first' => 597, 'cd' => false, 'note' => 'first one'],
                ],
                [
                    'spell' => 70744, 'name' => 'Blistering Zombie', 'roles' => ['melee', 'tank'], 'important' => true,
                    'text' => 'Explodes when it dies and leaves acid on everyone close. Kill it at range, or step back for the last hits.',
                    'timer' => ['event' => 'EVENT_BLISTERING_ZOMBIE_SUMMONER', 'first' => 596, 'cd' => false, 'note' => 'first one'],
                ],
                [
                    'spell' => 70633, 'name' => 'Gluttonous Abomination', 'roles' => ['tank'],
                    'text' => 'Its Gut Spray raises physical damage taken; tank it facing away. Rot Worms crawl out when it dies and are killed with area damage.',
                    'timer' => ['event' => 'EVENT_GLUTTONOUS_ABOMINATION_SUMMONER', 'first' => 594, 'cd' => false, 'note' => 'first one'],
                ],
                [
                    'spell' => 71189,
                    'text' => 'At 100 % health she destroys all remaining adds and the encounter is won.',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Kill order: Blazing Skeleton, Suppressers, Risen Archmage, Blistering Zombie, Abomination.',
            'Adds enter through the four side doors. Split damage dealers left and right so every add is reached quickly.',
            'Waves come faster the longer the fight lasts. It is a race between her health and the add pressure.',
        ],
        'tank' => [
            'Pick up Abominations and Archmages. Turn Abominations away from the raid.',
            'Do not tank a Blistering Zombie through its death: move out for the explosion.',
        ],
        'healer' => [
            'Portal healers: take every portal, collect as many clouds as possible, then pour everything into Valithria.',
            'At least one healer stays outside for the raid, above all during Lay Waste.',
        ],
        'melee' => [
            'Suppressers at Valithria are yours. Interrupt Frostbolt Volley on Archmages.',
            'Back off before a Blistering Zombie dies.',
        ],
        'ranged' => [
            'Skeletons first, always. Then zombies, which are best killed from range.',
        ],
    ],
    'heroic' => 'Nightmare Portals instead of Dream Portals: the buff stacks damage the healer who carries them. After 7 minutes she yells a warning; the script casts no enrage spell at that point.',
    'verify' => [
        'Add wave intervals are periodic aura timers from spell data that shrink with every tick; only the first spawn times are in the script.',
        'Heroic: the 7 minute event only triggers a yell in the script. Check in game whether anything else happens.',
        'Current mod-playerbots (December 2026) sends healer bots through the portals when more than one healer is present. TheraWoW\'s module version is unknown: check in game.',
    ],
    'group' => [
        'Healers decide this fight. With one healer that healer stays outside for the raid, so nobody takes the portals and she fills up slowly.',
        'With two healers one goes through the portals and one stays outside. A druid healer always stays outside.',
        'Tanks pick up Abominations and Archmages, damage dealers split left and right.',
        'If you can only bring six, make the sixth a healer for this fight.',
    ],
];
