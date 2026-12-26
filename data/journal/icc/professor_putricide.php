<?php

return [
    'summary' => 'Three phases at 80 % and 35 %. Phases 1 and 2 are about his experiments: a green ooze that the raid stacks for and an orange gas cloud that its target runs from. One tank drives the Abomination. Phase 3 is a burn with a tank debuff that keeps stacking.',
    'phases' => [
        [
            'name' => 'Phase 1',
            'trigger' => 'Pull, until 80 %',
            'abilities' => [
                [
                    'spell' => 70311, 'name' => 'Mutated Abomination', 'roles' => ['tank'], 'important' => true,
                    'text' => 'One tank drinks from the table and becomes the Abomination. It eats Slime Puddles to gain energy, spends the energy on Regurgitated Ooze to slow the experiment adds, and weakens the boss with Mutated Slash.',
                ],
                [
                    'spell' => 70341, 'important' => true,
                    'text' => 'Two puddles land on random players and keep growing. Move out; the Abomination eats them. All phases.',
                    'timer' => 'EVENT_SLIME_PUDDLE',
                ],
                [
                    'spell' => 70351, 'important' => true,
                    'text' => '2.5 s cast that releases one add, alternating between a green Volatile Ooze and an orange Gas Cloud. Not used in phase 3.',
                    'timer' => 'EVENT_UNSTABLE_EXPERIMENT',
                ],
                [
                    'spell' => 70447, 'important' => true,
                    'text' => 'Green ooze: roots a random player and crawls towards it. Its explosion is split between everyone near the victim, so the raid stacks on the rooted player while killing the ooze.',
                    'arrow' => ['mode' => 'to', 'aura' => 70447],
                ],
                [
                    'spell' => 70672, 'important' => true,
                    'text' => 'Gas cloud: follows one player who carries ten stacks that tick away one by one. If the cloud catches the player, the remaining stacks hit the whole raid. The target runs, everyone else kills the cloud.',
                    'arrow' => ['mode' => 'away', 'aura' => 70672, 'distance' => 10],
                ],
                [
                    'spell' => 70911, 'heroicOnly' => true, 'important' => true,
                    'text' => 'Heroic only: a plague whose damage rises every second. Standing next to another player hands it over; whoever gave it away takes more damage from it for a minute. Pass it around before it gets too strong.',
                    'timer' => 'EVENT_UNBOUND_PLAGUE',
                ],
                [
                    'spell' => 47008,
                    'text' => 'Hard enrage after 10 minutes.',
                    'timer' => 'EVENT_BERSERK',
                ],
            ],
        ],
        [
            'name' => 'Transition',
            'trigger' => 'At 80 % and at 35 %',
            'abilities' => [
                [
                    'spell' => 71617, 'important' => true,
                    'text' => 'Normal mode: he stuns the whole room, runs to his table and drinks. Adds that are still alive are stunned too. All ability timers are pushed back by 24 s.',
                    'heroic' => 'No stun. He releases an ooze and a gas cloud at the same time and drinks 25 s later; ability timers are pushed back by 49 s.',
                ],
                [
                    'spell' => 74118, 'name' => 'Ooze Variable / Gas Variable', 'heroicOnly' => true, 'size' => 25,
                    'text' => '25-player heroic only: half the raid can only damage the ooze, the other half only the gas cloud, and each add picks its target from its own half.',
                ],
            ],
        ],
        [
            'name' => 'Phase 2',
            'trigger' => '80 % to 35 %',
            'abilities' => [
                [
                    'spell' => 70852, 'important' => true,
                    'text' => 'He lobs green goo at one player (two on 25-player, three on 25-player heroic). Leave the impact spot: a hit slows attacks and casts for 15 s.',
                    'timer' => ['event' => 'EVENT_MALLEABLE_GOO', 'first' => 725, 'firstNote' => 'after the 80 % transition starts'],
                ],
                [
                    'spell' => 71255, 'roles' => ['tank', 'melee'], 'important' => true,
                    'text' => 'He drops gas bombs around himself. They damage and lower the hit chance of anyone close, and explode later. The tank moves him away from the bombs, melee follows.',
                    'timer' => ['event' => 'EVENT_CHOKING_GAS_BOMB', 'first' => 726, 'firstNote' => 'after the 80 % transition starts'],
                ],
            ],
        ],
        [
            'name' => 'Phase 3',
            'trigger' => 'Below 35 %',
            'abilities' => [
                [
                    'spell' => 72451, 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => 'Stacks on the current tank every 10 s. Each stack adds raid-wide damage. The Abomination is gone, so its driver is the second tank: swap to share the stacks.',
                    'timer' => ['event' => 'EVENT_MUTATED_PLAGUE', 'first' => 731, 'firstNote' => 'after the 35 % transition starts'],
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Green ooze: run to the rooted player and kill the ooze. Orange cloud: its target runs along the wall, the rest kill the cloud.',
            'Stay out of Slime Puddles and away from Malleable Goo and gas bombs.',
            'Push him into each transition with no add alive.',
            'Phase 3: no more adds, slime keeps filling the room. Use everything, he has to die before the tank stacks get too high.',
        ],
        'tank' => [
            'Abomination: eat puddles, slow every add as it spawns, keep Mutated Slash on the boss.',
            'Boss tank: drag him out of Choking Gas Bombs and along the wall so the puddles stay in one area.',
            'Phase 3: swap on Mutated Plague every stack or two.',
        ],
        'healer' => [
            'The rooted ooze target and the plague target take the big single-target damage.',
            'Phase 3 raid damage grows with every Mutated Plague stack. Spread cooldowns over the end.',
        ],
        'melee' => [
            'Switch to every add; for the green ooze that means standing in the stack.',
            'Follow the tank out of gas bombs at once: the hit penalty is worse than the lost uptime.',
        ],
        'ranged' => [
            'Adds first. Keep moving out of puddles and goo; goo is aimed at your position.',
        ],
    ],
    'heroic' => 'Unbound Plague from the start. Transitions have no stun and release both adds at once; on 25-player the raid is split into an ooze half and a gas half.',
    'verify' => [
        'The length of the drink casts (Create Concoction, Guzzle Potions) is taken from spell data at run time and is not in the script.',
    ],
    'group' => [
        'all' => [
            'The second tank drives the abomination. The bots only do that with a second tank in the group; without one nobody eats the puddles.',
            'Phase 3: both tanks swap on Mutated Plague.',
            'With so few players every add counts: all damage dealers on the ooze or the cloud first, then back to the boss. Slows from a frost mage, hunter or death knight help the abomination.',
            'Sixth player (healer): phase 3 raid damage grows with every plague stack; two healers make the end much safer.',
        ],
        'tank' => [
            'As main tank you stay on the boss; leave the abomination to the second tank.',
        ],
    ],
];
