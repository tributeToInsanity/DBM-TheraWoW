<?php

return [
    'summary' => 'Two sisters with shared health, one of Light and one of Dark. Every player carries a Light or a Dark Essence from the portals in the room, and the colour decides which sister, which orbs and which special ability hurt.',
    'phases' => [
        [
            'name' => 'Fight',
            'trigger' => 'Pull',
            'abilities' => [
                [
                    'spell' => 65686, 'name' => 'Light and Dark Essence', 'important' => true,
                    'text' => 'Click one of the four portals to take a colour. You absorb damage of your own colour, deal more damage to the sister of the other colour and less to your own.',
                ],
                [
                    'spell' => 67590, 'important' => true,
                    'text' => 'Orbs float through the room. An orb of your colour gives stacks; at 100 stacks you deal much more damage for 20 s. An orb of the other colour hurts you. Catch your own, avoid the others.',
                    'timer' => ['event' => 'EVENT_BULLET_BURST', 'first' => 168, 'note' => 'new burst of orbs'],
                ],
                [
                    'spell' => 66046, 'name' => 'Light Vortex / Dark Vortex', 'important' => true,
                    'text' => 'One sister casts for 8 s and then pulses damage of her colour on everyone for 5 s. Everyone switches to that colour before the cast ends and takes almost no damage.',
                ],
                [
                    'spell' => 65876, 'important' => true,
                    'text' => 'One sister shields herself and starts a 15 s heal for both. Break the shield with damage and interrupt the cast. Players of the other colour do most of the shield damage. Meanwhile the other sister dual wields and hits her tank harder.',
                ],
                [
                    'spell' => 66075, 'roles' => ['tank', 'healer'],
                    'text' => 'Each sister strikes her tank and raises its damage taken for 15 s.',
                    'timer' => ['event' => 'EVENT_SPELL_SPIKE', 'first' => 170],
                ],
                [
                    'spell' => 67297, 'name' => 'Touch of Light / Touch of Darkness', 'heroicOnly' => true, 'important' => true,
                    'text' => 'Heroic only: a player is marked and damages everyone of the other colour close by for 20 s. Either the player changes colour or moves away from the others.',
                    'timer' => ['event' => 'EVENT_SPELL_TOUCH', 'first' => 172, 'cd' => 418],
                ],
                [
                    'spell' => 64238,
                    'text' => 'Hard enrage after 8 minutes, on heroic after 6.',
                    'timer' => ['event' => 'EVENT_BERSERK', 'first' => 167],
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Simple setup: everybody takes the same colour and attacks the sister of the other colour.',
            'Vortex of the other colour: run to a portal and switch for the cast, then switch back. Vortex of your colour: keep going.',
            'Twin\'s Pact: all damage on the shield, then interrupt.',
        ],
        'tank' => [
            'One tank per sister, each with the colour of the sister it tanks so her aura damage is absorbed.',
            'During Twin\'s Pact the other sister dual wields: use a cooldown.',
        ],
        'healer' => [
            'Damage comes from orbs of the wrong colour and from a vortex somebody failed to switch for.',
        ],
        'melee' => [
            'Keep an interrupt ready for Twin\'s Pact as soon as the shield breaks.',
        ],
        'ranged' => [
            'Collect orbs of your colour on the way for the damage buff, stay clear of the others.',
        ],
    ],
    'heroic' => 'The Touch debuffs force individual colour changes, and the enrage comes after 6 minutes.',
    'verify' => [
        'The special abilities (two vortices, two pacts, in random order) are driven by a periodic aura; its interval is spell data, not script. DBM uses 45 s.',
    ],
];
