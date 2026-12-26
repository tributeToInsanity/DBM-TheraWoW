<?php

return [
    'summary' => 'Three princes share one health pool. Only the prince with Invocation of Blood takes damage, and the invocation moves to another prince every 46 s. Each prince has one mechanic that gets worse while he is empowered.',
    'phases' => [
        [
            'name' => 'Fight',
            'trigger' => 'Pull',
            'abilities' => [
                [
                    'spell' => 70952, 'important' => true,
                    'text' => 'Marks the prince who can be damaged; the other two only take threat. Valanar starts. Everyone switches to the new prince when it moves.',
                    'timer' => 'EVENT_INVOCATION_OF_BLOOD',
                ],
                [
                    'spell' => 72053, 'roles' => ['ranged'], 'important' => true,
                    'text' => 'Valanar: a bomb sinks slowly to the floor and explodes there, knocking everyone back. Hits push it back up. One ranged player keeps each bomb in the air.',
                    'timer' => 'EVENT_KINETIC_BOMB',
                ],
                [
                    'spell' => 72037,
                    'text' => 'Valanar: a vortex forms next to a random player and starts knocking back whoever is close after 4.5 s. Move away from it.',
                    'timer' => ['event' => 'EVENT_SHOCK_VORTEX', 'cd' => 1060],
                ],
                [
                    'spell' => 72039, 'important' => true,
                    'text' => 'Valanar while empowered: 4.5 s cast, then a vortex on every player that hits and knocks back those standing near. Everyone spreads out before the cast ends.',
                    'timer' => ['event' => 'EVENT_SHOCK_VORTEX', 'first' => false, 'cd' => 1054],
                ],
                [
                    'spell' => 71807, 'roles' => ['tank', 'melee'],
                    'text' => 'Taldaram: cone of fire in front of him that burns for 8 s and slows. Only his tank stands in front.',
                    'timer' => 'EVENT_GLITTERING_SPARKS',
                ],
                [
                    'spell' => 71718,
                    'text' => 'Taldaram: 3 s cast, then a ball of flame flies to a random player and explodes there. Keep away from the target.',
                    'timer' => ['event' => 'EVENT_CONJURE_FLAME', 'cd' => 710],
                ],
                [
                    'spell' => 72040, 'important' => true,
                    'text' => 'Taldaram while empowered: the ball chases its target and loses power each time it flares at a player it passes. The target runs away from it, the others stand in its path so it is weak on arrival.',
                    'timer' => ['event' => 'EVENT_CONJURE_FLAME', 'first' => false, 'cd' => 705],
                ],
                [
                    'spell' => 71943, 'roles' => ['tank'], 'important' => true,
                    'text' => 'Keleseth: summons a Dark Nucleus. It attaches to whoever damages it and reduces that player\'s shadow damage taken. Keleseth\'s tank collects several of them.',
                    'timer' => 'EVENT_SHADOW_RESONANCE',
                ],
                [
                    'spell' => 71815, 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => 'Keleseth while empowered: his shadow bolts on his tank become lethal without Dark Nuclei. A ranged tank with three or more nuclei holds him.',
                ],
                [
                    'spell' => 72999, 'heroicOnly' => true, 'important' => true,
                    'text' => 'Heroic only: moving deals shadow damage that rises with every second of movement. Standing still for 10 s resets it. Move in short bursts and only when needed.',
                ],
                [
                    'spell' => 26662,
                    'text' => 'Hard enrage after 10 minutes.',
                    'timer' => ['event' => 'EVENT_BERSERK', 'class' => 'boss_prince_valanarAI'],
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Damage only the empowered prince. The order after Valanar is random, then it repeats.',
            'Valanar empowered: spread for Empowered Shock Vortex. Taldaram empowered: soak the flame ball on its way, its target runs.',
            'Keep every Kinetic Bomb in the air.',
        ],
        'tank' => [
            'Valanar and Taldaram can share a melee tank. Keleseth needs his own ranged tank who gathers Dark Nuclei by hitting them.',
            'Tank Taldaram facing away from the raid.',
        ],
        'healer' => [
            'Keleseth\'s tank takes the heaviest hits while Keleseth is empowered.',
            'Raid damage spikes come from vortices, the flame ball and a dropped Kinetic Bomb.',
        ],
        'melee' => [
            'Follow the invocation. Leave the nuclei to Keleseth\'s tank: area attacks pull them away.',
        ],
        'ranged' => [
            'One player per Kinetic Bomb. The rest follow the invocation.',
            'On 10-player a bomb comes every 30.5 s, on 25-player every 20.5 s.',
        ],
    ],
    'heroic' => 'Shadow Prison punishes every second of movement, which makes the spreading and the flame ball soak much tighter.',
    'group' => [
        'all' => [
            'The second tank takes Keleseth and collects the Dark Nuclei, the main tank holds Valanar and Taldaram.',
            'Only ranged damage dealers take Kinetic Bombs, healers do not. One ranged player can fall behind; a seventh player (ranged) fixes that.',
            'Damage only ever counts on the empowered prince: classes that switch targets without losing damage (rogue, warrior, mage) do best.',
        ],
        'melee' => [
            'Stay on whichever prince is empowered.',
        ],
        'ranged' => [
            'Keep every Kinetic Bomb in the air together with the ranged bots, then back to the empowered prince.',
        ],
    ],
];
