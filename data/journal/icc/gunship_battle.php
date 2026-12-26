<?php

return [
    'summary' => 'Two ships fight side by side. Most of the raid defends its own deck and fires the cannons; a boarding team with a tank jumps over to kill the mage that freezes the cannons. The enemy ship has to be destroyed before yours.',
    'phases' => [
        [
            'name' => 'Ship battle',
            'trigger' => 'Talk to your captain; combat starts when the enemy ship is alongside',
            'abilities' => [
                [
                    'spell' => 69399, 'important' => true,
                    'text' => 'The cannons on your deck are the only way to damage the enemy ship. Cannon Blast builds heat, Incinerating Blast spends all of it for a big hit.',
                ],
                [
                    'spell' => 69487,
                    'text' => 'A cannon that reaches full heat locks up for a moment. Spend the heat with Incinerating Blast before that.',
                ],
                [
                    'spell' => 69705, 'important' => true,
                    'text' => 'An enemy mage freezes your cannons for as long as it channels. The boarding team kills it. The first mage appears once the enemy ship is below 90 % (not in the first 45 s), the next ones 30-33.5 s after the previous one died.',
                    'timer' => ['event' => 'EVENT_SUMMON_MAGE', 'class' => 'npc_muradin_bronzebeard_igbAI', 'first' => false, 'cd' => 1231, 'note' => 'after the previous mage died'],
                ],
                [
                    'name' => 'Boarding party', 'icon' => 'Interface\\Icons\\Ability_Warrior_Charge', 'roles' => ['tank', 'melee'], 'important' => true,
                    'text' => 'A portal opens on your deck: two soldiers and one sergeant (four and two on 25-player). Tank the sergeant and kill them all quickly.',
                    'timer' => ['event' => 'EVENT_ADDS', 'class' => 'npc_muradin_bronzebeard_igbAI', 'first' => 1194, 'firstNote' => 'after combat starts'],
                ],
                [
                    'spell' => 71188,
                    'text' => 'Every enemy add grows stronger the longer it lives: Experienced after 100 s, then Veteran and Elite. Do not leave old adds standing.',
                    'heroic' => 'A fourth step makes Elite adds enrage.',
                ],
                [
                    'spell' => 69652, 'roles' => ['tank', 'melee'],
                    'text' => 'Sergeant: whirlwind for 6 s. Melee step back.',
                    'timer' => ['event' => 'EVENT_BLADESTORM', 'firstNote' => 'after the sergeant engages'],
                ],
                [
                    'spell' => 69651, 'roles' => ['tank', 'healer'],
                    'text' => 'Sergeant: reduces healing on its target for 10 s.',
                    'timer' => ['event' => 'EVENT_WOUNDING_STRIKE', 'firstNote' => 'after the sergeant engages'],
                ],
                [
                    'spell' => 69638, 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => 'The enemy captain defends his deck and hits harder with every swing while he is fought. The boarding team stays only as long as it takes to kill the mage, then jumps back and lets the stacks drop.',
                ],
                [
                    'spell' => 15284, 'roles' => ['tank', 'melee'],
                    'text' => 'Enemy captain: frontal cleave. Only the boarding tank stands in front of him.',
                    'timer' => ['event' => 'EVENT_CLEAVE', 'class' => 'npc_muradin_bronzebeard_igbAI', 'firstNote' => 'after the captain engages'],
                ],
                [
                    'spell' => 70609,
                    'text' => 'Enemy artillery shells your deck. Leave the marked impact spots. Dead gunners and artillery crews are replaced 30 s later, so killing them only buys time.',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Two players man the cannons for the whole fight (more on 25-player).',
            'When the cannons freeze, the boarding team uses the rocket packs to jump over, kills the mage and comes straight back.',
            'Everyone else kills the boarding parties on the own deck and avoids artillery impacts.',
        ],
        'tank' => [
            'One tank holds the sergeants at home. The other jumps over with the boarding team and keeps the enemy captain busy, facing him away from the others.',
            'Watch the captain\'s Battle Fury stacks and leave before they get out of hand.',
        ],
        'healer' => [
            'The boarding tank needs a healer in range: heal from the edge of your own deck or jump along.',
            'Wounding Strike halves healing on the home tank for 10 s.',
        ],
        'melee' => [
            'Kill boarders on your deck; go with the boarding team for the mage.',
            'Step away from a sergeant in Bladestorm.',
        ],
        'ranged' => [
            'Good cannon crew. Otherwise shoot boarders and, from your own deck, the enemy gunners.',
        ],
    ],
    'heroic' => 'Adds get a further rank that enrages them, so long-lived adds become dangerous. Rocket packs and cannons work the same.',
    'verify' => [
        'Captain timers are identical for both factions in the script; the journal shows the values of the Alliance captain AI, which is the enemy of a Horde raid.',
        'Current mod-playerbots (December 2026) puts damage-dealer bots into the cannons and gives them rocket packs. TheraWoW\'s module version is unknown: check in game.',
    ],
    'group' => [
        'setup' => ['ot' => 'damage'],
        'setupSize' => 10,
        'all' => [
            'On 10-player one tank is enough: it stays on your deck with the boarding parties. The boarding team kills the mage and comes straight back.',
            'There are two cannons. Damage-dealer bots climb in by themselves.',
            'A hunter\'s Misdirection hands each boarding party to the tank as it lands.',
            'Sixth player (healer): covers your deck while the first one follows the boarding team. Seventh (ranged): shoots the enemy riflemen.',
        ],
        'tank' => [
            'Stay on your deck and pick up every boarding party as it lands.',
        ],
        'healer' => [
            'With five you heal from the edge of your own ship, so you reach the boarding team too.',
        ],
        'melee' => [
            'Take a cannon if one is free, otherwise board with the team when the cannons freeze.',
        ],
        'ranged' => [
            'Take a cannon if one is free, otherwise shoot the riflemen from your deck.',
        ],
    ],
];
