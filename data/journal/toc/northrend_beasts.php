<?php

return [
    'summary' => 'Three fights in a row without a break: Gormok with his snobolds, the two jormungar Acidmaw and Dreadscale, then Icehowl. The next beast enters as soon as the previous one is dead.',
    'phases' => [
        [
            'name' => 'Gormok the Impaler',
            'trigger' => 'Start of the encounter',
            'abilities' => [
                [
                    'spell' => 66331, 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => 'Stacking bleed on the current tank that lasts 30 s. Tanks swap at two or three stacks.',
                    'timer' => 'EVENT_SPELL_IMPALE',
                ],
                [
                    'spell' => 67648, 'important' => true,
                    'text' => 'Damage to everyone near him and an interrupt for casters in range. Casters and healers stay away from him.',
                    'timer' => 'EVENT_SPELL_STAGGERING_STOMP',
                ],
                [
                    'spell' => 66406, 'name' => 'Snobold Vassal', 'roles' => ['melee', 'ranged'], 'important' => true,
                    'text' => 'He throws a snobold onto a player. It stuns and interrupts its victim and stays until it is killed. Each thrown snobold also makes Gormok hit harder. Kill the snobold on the player at once.',
                    'timer' => 'EVENT_PICK_SNOBOLD_TARGET',
                ],
                [
                    'spell' => 66313,
                    'text' => 'Snobolds throw fire bombs that leave burning ground. Move out.',
                    'timer' => ['event' => 'EVENT_SPELL_FIRE_BOMB', 'first' => 115, 'cd' => 302, 'firstNote' => 'per snobold'],
                ],
            ],
        ],
        [
            'name' => 'Acidmaw and Dreadscale',
            'trigger' => 'Gormok dies',
            'abilities' => [
                [
                    'spell' => 66901, 'important' => true,
                    'text' => 'Acidmaw poisons players with a toxin that slows more and more until the victim cannot move or act. It is removed by touching a player who burns with Dreadscale\'s bile.',
                    'timer' => ['event' => 'EVENT_SPELL_SPRAY', 'first' => 718, 'cd' => 851, 'firstNote' => 'Acidmaw while rooted in place'],
                ],
                [
                    'spell' => 66902, 'important' => true,
                    'text' => 'Dreadscale sets players on fire. A burning player damages those next to it, and is the cure for Acidmaw\'s paralysis: run to the paralysed players, then away from everyone else.',
                    'timer' => ['event' => 'EVENT_SPELL_SPRAY', 'first' => 720, 'cd' => 853, 'firstNote' => 'Dreadscale while rooted in place'],
                    'arrow' => ['mode' => 'to', 'target' => 'player'],
                ],
                [
                    'spell' => 66824, 'name' => 'Paralytic Bite / Burning Bite', 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => 'The worm that is moving around bites its tank and applies its toxin or bile. The two tanks cure each other.',
                    'timer' => ['event' => 'EVENT_SPELL_BITE', 'first' => 726, 'cd' => 862, 'firstNote' => 'after the worm emerges'],
                ],
                [
                    'spell' => 66821, 'name' => 'Acidic Spew / Molten Spew', 'roles' => ['tank', 'melee'],
                    'text' => 'The moving worm breathes a cone in front of itself. Only its tank stands there.',
                    'timer' => ['event' => 'EVENT_SPELL_SPEW', 'first' => 727, 'cd' => 866, 'firstNote' => 'after the worm emerges'],
                ],
                [
                    'spell' => 66883, 'roles' => ['tank', 'melee'],
                    'text' => 'The moving worm leaves a poison cloud that grows for 30 s. The tank drags the worm away from it.',
                    'timer' => ['event' => 'EVENT_SPELL_SLIME_POOL', 'first' => 728, 'cd' => 870, 'firstNote' => 'after the worm emerges'],
                ],
                [
                    'spell' => 66794, 'roles' => ['melee'],
                    'text' => 'The rooted worm whirls and knocks back everyone near it.',
                    'timer' => ['event' => 'EVENT_SPELL_SWEEP', 'first' => 721, 'cd' => 857, 'firstNote' => 'after the worm emerges'],
                ],
                [
                    'name' => 'Submerge and swap', 'icon' => 'Interface\\Icons\\Ability_Hunter_Pet_Worm',
                    'text' => 'Both worms dive and come up again with swapped roles: the one that was rooted now moves, and the other way round.',
                    'timer' => ['event' => 'EVENT_SUBMERGE', 'first' => 730, 'cd' => false, 'firstNote' => 'after each emerge'],
                ],
                [
                    'spell' => 68335, 'important' => true,
                    'text' => 'When one worm dies the other enrages. Bring both low and kill them close together.',
                ],
            ],
        ],
        [
            'name' => 'Icehowl',
            'trigger' => 'Both worms are dead',
            'abilities' => [
                [
                    'spell' => 66770, 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => 'Heavy hit on the tank with a 2.5 s stun. A second tank has to be next in threat.',
                    'timer' => 'EVENT_SPELL_FEROCIOUS_BUTT',
                ],
                [
                    'spell' => 66688, 'roles' => ['healer'],
                    'text' => 'Frost breath in a cone at a random player; victims are frozen for a few seconds.',
                    'timer' => 'EVENT_SPELL_ARCTIC_BREATH',
                ],
                [
                    'spell' => 67345, 'roles' => ['melee'],
                    'text' => 'Damage and knockback around him.',
                    'timer' => 'EVENT_SPELL_WHIRL',
                ],
                [
                    'spell' => 66683, 'important' => true,
                    'text' => 'He jumps to the middle and knocks everyone to the wall, stunned. Then he stares at one player, roars and charges through that spot into the wall about 7 s later. Everybody runs sideways out of the line.',
                    'timer' => ['event' => 'EVENT_JUMP_MIDDLE', 'first' => 1097, 'cd' => 1149, 'note' => '30-50 s after a charge that hit, 44-47 s after one that missed'],
                    'arrow' => ['mode' => 'away', 'target' => 'player'],
                ],
                [
                    'spell' => 66758,
                    'text' => 'If the charge hits nobody he is stunned for 15 s and takes extra damage: use cooldowns.',
                ],
                [
                    'spell' => 66759, 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => 'If the charge hits a player he enrages for 15 s. Remove it with a tranquilizing effect or use tank cooldowns.',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Gormok: casters outside Staggering Stomp range, snobolds die first, leave fire.',
            'Worms: burning players run to paralysed players and then away. Kill both worms close together.',
            'Icehowl: after Massive Crash watch who he stares at and run sideways. A missed charge is the damage window.',
        ],
        'tank' => [
            'Gormok: swap on Impale.',
            'Worms: one tank each. The tank on the moving worm faces it away and pulls it out of the poison cloud. Tanks cure each other with fire on poison.',
            'Icehowl: both tanks high on threat, he keeps attacking while one is stunned.',
        ],
        'healer' => [
            'Stay out of Stomp range. Impale ticks harder with each stack.',
            'Worms: paralysed players cannot heal or dispel; watch for burning players running through the raid.',
        ],
        'melee' => [
            'Kill the snobold on your neighbour. Stay behind the worms, away from the rooted one when it sweeps.',
        ],
        'ranged' => [
            'Spread out against fire bombs and Burning Spray. You are the first to reach a snobold on a healer.',
        ],
    ],
    'heroic' => 'The next beast enters on a timer whether or not the previous one is dead, and the snobolds do not die with Gormok.',
    'verify' => [
        'Heroic entry timers of the beasts are in the instance script, not in the boss script that was extracted.',
        'Jormungar timers start in ScheduleEvents(), which runs after every emerge, not only at the start.',
    ],
];
