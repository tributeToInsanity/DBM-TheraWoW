<?php

return [
    'summary' => 'A damage race in a gas-filled room. He inhales the gas three times and hits harder each time, then breathes it all out. Gas Spores make the raid resistant to that breath: everybody has to be next to a spore carrier when it bursts.',
    'phases' => [
        [
            'name' => 'Fight',
            'trigger' => 'Pull',
            'abilities' => [
                [
                    'spell' => 69157,
                    'text' => 'The gas in the room damages everyone all the time. It gets weaker with each Inhale Blight and returns in full after Pungent Blight.',
                ],
                [
                    'spell' => 69165, 'roles' => ['tank', 'healer'], 'important' => true,
                    'text' => '3.5 s cast, three times in a row. Each one weakens the room gas but raises his damage and attack speed. The fourth time he casts Pungent Blight instead.',
                    'timer' => 'EVENT_INHALE_BLIGHT',
                ],
                [
                    'spell' => 69195, 'important' => true,
                    'text' => '3 s cast, 34 s after the third inhale: heavy shadow damage to everyone. Three stacks of Inoculated are needed to live through it. His inhale stacks are reset afterwards.',
                ],
                [
                    'spell' => 69278, 'important' => true,
                    'text' => 'Two players (three on 25-player) carry a spore that bursts after 12 s. The burst damages everyone nearby and gives them one stack of Inoculated. Everyone has to stand next to a carrier.',
                    'timer' => 'EVENT_GAS_SPORE',
                    'arrow' => ['mode' => 'to', 'aura' => 69279, 'time' => 12],
                ],
                [
                    'spell' => 69291,
                    'text' => 'Reduces shadow damage taken, up to three stacks, lasts 2 minutes. One stack per spore burst.',
                ],
                [
                    'spell' => 69240, 'roles' => ['ranged', 'healer'], 'important' => true,
                    'text' => 'Hits an area at range. Victims are disoriented for 6 s and damage players next to them. Ranged players stand spread out, except when collecting a spore. Never sooner than 20 s after a Gas Spore.',
                    'timer' => 'EVENT_VILE_GAS',
                ],
                [
                    'spell' => 72219, 'roles' => ['tank'], 'important' => true,
                    'text' => 'Stacks on the current tank and raises that tank\'s damage. Ten stacks kill the tank and hurt everyone around. Taunt at nine at the latest.',
                    'timer' => 'EVENT_GASTRIC_BLOAT',
                ],
                [
                    'spell' => 72296, 'heroicOnly' => true, 'important' => true,
                    'text' => 'Heroic only: Putricide throws goo from the balcony at a random player who is not tanking. Leave the impact spot; being hit slows attacks and casts for 20 s.',
                    'timer' => 'EVENT_FESTERGUT_GOO',
                ],
                [
                    'spell' => 47008,
                    'text' => 'Hard enrage after 5 minutes.',
                    'timer' => 'EVENT_BERSERK',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Spores: one carrier goes to the melee group, the other stays with the ranged group, everyone else gathers at the nearer one. Spread again after the burst.',
            'You get three spore rounds before the first Pungent Blight. Miss none.',
            'The enrage is tight. Damage dealers stay on the boss whenever they are not moving for a spore.',
        ],
        'tank' => [
            'Swap on Gastric Bloat so nobody reaches ten stacks. The tank with stacks deals more damage and should use it.',
            'His hits are heaviest after the third inhale: save cooldowns for that stretch.',
        ],
        'healer' => [
            'Raid damage is highest at the start of each cycle, tank damage at the end.',
            'Stand spread out with the ranged group, move in for spores.',
        ],
        'melee' => [
            'If you carry a spore, stay in melee. If no carrier is in melee, a ranged carrier comes to you.',
        ],
        'ranged' => [
            'Stay spread out for Vile Gas, stack on the ranged spore carrier for the last seconds of each spore.',
            'A third carrier on 25-player goes wherever a group has none.',
        ],
    ],
    'heroic' => 'Putricide adds Malleable Goo from the balcony every 15-20 s.',
    'group' => [
        'all' => [
            'Two spore carriers in a group of five: everyone gathers at a carrier. The bots do this by themselves, tanks stay put.',
            'The Gastric Bloat swap needs both tanks.',
            'Pungent Blight and the room gas are shadow damage: a priest\'s Shadow Protection or a paladin\'s Shadow Resistance Aura takes the edge off.',
            'Damage race: a seventh damage dealer is worth more here than an extra healer.',
        ],
        'tank' => [
            'Hand him to the second tank before you reach nine stacks.',
        ],
    ],
];
