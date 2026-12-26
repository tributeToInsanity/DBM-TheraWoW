<?php

return [
    'summary' => 'One phase. Infected players spawn small oozes that are merged into one big ooze, which a kiter drags around the outside of the room until it explodes. The raid stays on the boss in the middle.',
    'phases' => [
        [
            'name' => 'Fight',
            'trigger' => 'Pull',
            'abilities' => [
                [
                    'spell' => 69674, 'important' => true,
                    'text' => 'Disease on a random player who is not tanking: damage and reduced healing. When it is removed or runs out after 12 s, a Little Ooze spawns at that spot. Run to the edge of the room first, then get cleansed.',
                    'timer' => ['event' => 'EVENT_MUTATED_INFECTION', 'note' => '25-player: 2 s shorter every 90 s, down to 6 s'],
                ],
                [
                    'spell' => 69760, 'name' => 'Little and Big Ooze', 'roles' => ['tank'], 'important' => true,
                    'text' => 'Two Little Oozes that touch merge into a Big Ooze; further Little Oozes are absorbed by it. Oozes damage everyone close to them. The kiter keeps the Big Ooze moving and never lets it hit.',
                ],
                [
                    'spell' => 69839, 'important' => true,
                    'text' => 'A Big Ooze that has absorbed five oozes stops and casts for 4 s, then slime rains on the spots where players stood at the start of the cast. Everyone moves away from where they were.',
                ],
                [
                    'spell' => 69774, 'roles' => ['tank'],
                    'text' => 'Oozes spit a slowing puddle at their target every 15 s. The kiter keeps moving out of it.',
                    'timer' => ['event' => 'EVENT_STICKY_OOZE', 'first' => 474, 'cd' => 490, 'firstNote' => 'after the ooze spawns'],
                ],
                [
                    'spell' => 69508, 'important' => true,
                    'text' => 'He turns to a random player and sprays a cone for 5 s. Walk out of the cone; he does not follow.',
                    'timer' => 'EVENT_SLIME_SPRAY',
                ],
                [
                    'spell' => 69789, 'roles' => ['tank'], 'important' => true,
                    'text' => 'Putricide floods one quarter of the outer ring with slime that damages and slows. The quarters are flooded one after another. The kiter leaves the quarter that is about to flood.',
                    'timer' => 'EVENT_ROTFACE_OOZE_FLOOD',
                ],
                [
                    'spell' => 69240, 'heroicOnly' => true, 'roles' => ['ranged', 'healer'], 'important' => true,
                    'text' => 'Heroic only: Putricide throws Vile Gas at ranged players. Victims are disoriented for 6 s and damage players next to them. Ranged players spread out.',
                    'timer' => 'EVENT_ROTFACE_VILE_GAS',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Boss and raid in the middle, oozes on the outside.',
            'Infected: run to the kiter at the edge, get cleansed there, let the small ooze merge, walk back.',
            'Ooze explosion: move a few steps from where you stood. Slime Spray: step out of the cone.',
        ],
        'tank' => [
            'One tank holds the boss still in the middle, facing him wherever he likes: Slime Spray turns him anyway.',
            'The other tank kites the Big Ooze around the outer ring, away from flooded quarters, and picks up new Little Oozes by walking past them.',
        ],
        'healer' => [
            'Cleanse Mutated Infection only once the player has reached the edge.',
            'Infected players receive less healing; the ooze kiter needs steady heals.',
        ],
        'melee' => [
            'Stay behind the boss, step out of Slime Spray and back in.',
        ],
        'ranged' => [
            'Stand close to the middle so the run to the edge is short.',
            'A hunter or frost mage can help slow the Big Ooze.',
        ],
    ],
    'heroic' => 'Putricide throws Vile Gas at ranged players every 15-20 s, so the ranged group can no longer stack.',
    'verify' => [
        'The script has no enrage timer for Rotface (SAY_BERSERK is declared but never used).',
    ],
    'group' => [
        'all' => [
            'The main tank holds Rotface in the middle, the second tank kites the Big Ooze along the edge.',
            'A death knight or paladin makes the best ooze tank: Death Grip and Hand of Reckoning or Avenger\'s Shield pick up new Little Oozes at range.',
            'Mutated Infection is a disease: priests, paladins and shamans remove it once the player reaches the edge.',
            'Sixth player (healer): keeps the ooze kiter topped up while the first healer handles the middle.',
        ],
        'healer' => [
            'Cleanse Mutated Infection only once the player stands at the edge.',
        ],
    ],
];
