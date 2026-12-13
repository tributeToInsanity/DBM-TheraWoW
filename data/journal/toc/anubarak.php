<?php

return [
    'summary' => 'Ground phases alternate with burrow phases in which he chases players with spikes. At 30 % he stays up and drains the raid with Leeching Swarm. Frost spheres shot down from the air leave ice patches that stop burrowing.',
    'phases' => [
        [
            'name' => 'Ground',
            'trigger' => 'Pull, and again after each burrow phase',
            'abilities' => [
                [
                    'spell' => 66012, 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => 'Hits the tank and freezes it for 3 s.',
                    'timer' => 'EVENT_SPELL_FREEZING_SLASH',
                ],
                [
                    'spell' => 66013, 'roles' => ['healer'], 'important' => true,
                    'text' => 'Frost damage over 18 s on two players (five on 25-player).',
                    'timer' => 'EVENT_SPELL_PENETRATING_COLD',
                ],
                [
                    'spell' => 66332, 'roles' => ['tank'], 'important' => true,
                    'text' => 'One burrower (two on 25-player and on 10-player heroic, four on 25-player heroic). Tank them on an ice patch: below 80 % health they burrow and heal unless they stand on Permafrost. Several close together attack faster.',
                    'heroic' => 'Their Shadow Strike is an 8 s cast that has to be interrupted or stunned, on every burrower, every time.',
                    'timer' => 'EVENT_SUMMON_NERUBIAN',
                ],
                [
                    'spell' => 66193, 'roles' => ['ranged'], 'important' => true,
                    'text' => 'Shoot a frost sphere and it drops, leaving a patch of ice. Ice stops burrowers from digging in and stops the spikes of the burrow phase. Six spheres are up at a time.',
                    'heroic' => 'Spheres are not replaced: the six at the start are all there are.',
                ],
                [
                    'spell' => 26662,
                    'text' => 'Hard enrage after 10 minutes.',
                    'timer' => 'EVENT_ENRAGE',
                ],
            ],
        ],
        [
            'name' => 'Burrowed',
            'trigger' => '80 s after pull, then 74.5 s after he comes back up',
            'abilities' => [
                [
                    'spell' => 67574, 'important' => true,
                    'text' => 'He follows one player underground with a line of spikes that gets faster. The chased player runs onto an ice patch; a spike that hits ice stops and he picks a new target.',
                    'timer' => ['event' => 'EVENT_SUBMERGE', 'cd' => 353, 'note' => 'repeat counted from the emerge; he stays down about 65 s'],
                    'arrow' => ['mode' => 'away', 'aura' => 67574, 'distance' => 15],
                ],
                [
                    'spell' => 65774, 'name' => 'Swarm Scarabs', 'roles' => ['tank', 'melee'],
                    'text' => 'Small scarabs pour out while he is down. Collect them and kill them with area damage.',
                ],
            ],
        ],
        [
            'name' => 'Phase 3',
            'trigger' => 'Below 30 %',
            'abilities' => [
                [
                    'spell' => 66118, 'roles' => ['healer'], 'important' => true,
                    'text' => 'Drains a share of everyone\'s current health every second and heals him with it. The less health the raid has, the less he heals: keep players low but alive, tanks up.',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Drop one sphere near the tanks at the start and keep patches for the burrow phase.',
            'Burrow phase: chased player to the ice, everyone else away from that player and on the scarabs.',
            'Push him below 30 % right after a burrow phase and burn.',
        ],
        'tank' => [
            'One tank on the boss, one on the burrowers, both on or next to ice.',
            'Burrowers left alive in phase 3 keep hitting hard: kill them before 30 % if possible.',
        ],
        'healer' => [
            'Phase 3: do not top the raid up, the swarm heals him by what it takes. Keep the tanks and Penetrating Cold targets alive.',
        ],
        'melee' => [
            'Burrowers first, on the ice. Interrupt Shadow Strike on heroic.',
        ],
        'ranged' => [
            'Shoot spheres down where the raid leader wants the ice. On heroic every sphere counts.',
        ],
    ],
    'heroic' => 'Only six frost spheres for the whole fight, burrowers keep coming in phase 3 and cast Shadow Strike.',
    'verify' => [
        'The first Freezing Slash and add timers after an emerge differ from the pull values (boss_anubarak_trial.cpp:351-355); the journal shows the pull values.',
    ],
];
