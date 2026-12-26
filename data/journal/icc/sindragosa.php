<?php

return [
    'summary' => 'Ground and air phases alternate until 35 %, then a last phase with a stacking magic debuff that is dropped by hiding behind Ice Tombs. Positioning for Ice Tombs and running out of Blistering Cold decide the fight.',
    'phases' => [
        [
            'name' => 'Ground',
            'trigger' => 'Pull, and again after each landing',
            'abilities' => [
                [
                    'spell' => 70084, 'roles' => ['healer'],
                    'text' => 'Frost damage to the whole raid every few seconds for the entire fight.',
                ],
                [
                    'spell' => 70109, 'roles' => ['melee', 'tank'], 'important' => true,
                    'text' => 'Physical attacks on her can give the attacker a stacking frost damage debuff that lasts 8 s. Stop attacking for a moment when the stacks get high.',
                ],
                [
                    'spell' => 69762, 'roles' => ['ranged', 'healer'], 'important' => true,
                    'text' => 'On casters for 30 s (one healer and one damage dealer on 10-player, up to three each on 25-player). Every spell they cast builds Instability, which explodes 5 s after they stop casting. Cast a little, pause, let it go off small.',
                    'timer' => 'EVENT_UNCHAINED_MAGIC',
                ],
                [
                    'spell' => 69649, 'roles' => ['tank'], 'important' => true,
                    'text' => 'Frontal cone: frost damage and a long attack and movement slow. Only her tank stands in front.',
                    'timer' => 'EVENT_FROST_BREATH',
                ],
                [
                    'spell' => 19983, 'roles' => ['tank'],
                    'text' => 'Frontal cleave. Nobody but the tank in front of her.',
                    'timer' => 'EVENT_CLEAVE',
                ],
                [
                    'spell' => 71077, 'roles' => ['melee'],
                    'text' => 'Damage and knockback around the tip of her tail. Stand at her side, not behind her.',
                    'timer' => 'EVENT_TAIL_SMASH',
                ],
                [
                    'spell' => 70117, 'important' => true,
                    'text' => 'Pulls everyone to her. Blistering Cold follows 1 s later.',
                    'timer' => ['event' => 'EVENT_ICY_GRIP', 'first' => 333, 'cd' => false, 'note' => 'once per ground phase before 35 %'],
                ],
                [
                    'spell' => 70123, 'important' => true,
                    'text' => '5 s cast, then very high frost damage to everyone still near her. Run straight out the moment you are pulled in.',
                ],
                [
                    'spell' => 26662,
                    'text' => 'Hard enrage after 10 minutes.',
                    'timer' => 'EVENT_BERSERK',
                ],
            ],
        ],
        [
            'name' => 'Air',
            'trigger' => '50 s after pull, then every 110 s, until she is at 35 %',
            'abilities' => [
                [
                    'spell' => 70126, 'important' => true,
                    'text' => 'Marks two players (five on 25-player, six on 25-player heroic). 7 s later each is frozen in an Ice Tomb together with anyone standing close. Marked players run to their agreed spots, apart from each other and from the raid.',
                    'arrow' => ['mode' => 'away', 'aura' => 70126, 'distance' => 10],
                ],
                [
                    'spell' => 69846, 'important' => true,
                    'text' => 'Four bombs, 6 s apart; each explodes 5.5 s after it lands and hits everyone in line of sight. Stand behind an Ice Tomb. Break the tombs slowly so one still stands for the last bomb.',
                    'timer' => ['event' => 'EVENT_FROST_BOMB', 'first' => 426, 'firstNote' => 'after she reaches her air position'],
                ],
                [
                    'spell' => 71665,
                    'text' => 'A player left in an Ice Tomb starts to suffocate 22.5 s after the tomb appeared. Every tomb has to be broken before that.',
                ],
            ],
        ],
        [
            'name' => 'Phase 3',
            'trigger' => 'Below 35 %, once she is on the ground',
            'abilities' => [
                [
                    'spell' => 70128, 'important' => true,
                    'text' => 'A stack every few seconds on everyone in line of sight, each raising magic damage taken. Stand behind an Ice Tomb for a few seconds to let your stacks run out.',
                ],
                [
                    'spell' => 70126, 'name' => 'Frost Beacon (phase 3)', 'important' => true,
                    'text' => 'One player at a time is marked and entombed 7 s later. Place the tomb close behind the raid: it is the hiding spot for Mystic Buffet. Break it slowly.',
                    'timer' => ['event' => 'EVENT_ICE_TOMB', 'first' => 640, 'firstNote' => 'after phase 3 starts'],
                    'arrow' => ['mode' => 'away', 'aura' => 70126, 'distance' => 10],
                ],
                [
                    'spell' => 70117, 'name' => 'Icy Grip (phase 3)', 'important' => true,
                    'text' => 'Icy Grip and Blistering Cold now repeat. Run out as before, and mind where the Ice Tomb is.',
                    'timer' => ['event' => 'EVENT_ICY_GRIP', 'first' => 641, 'cd' => 558, 'firstNote' => 'after phase 3 starts', 'note' => 'repeat counted from Blistering Cold'],
                ],
                [
                    'spell' => 73061, 'roles' => ['tank'],
                    'text' => 'Frost Breath continues with a shorter slow. With Mystic Buffet stacks it hurts more each time: tanks swap to drop their stacks.',
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Ground: tank in front, everyone else at her sides. Icy Grip: run out at once.',
            'Air: marked players go to their spots, the rest stand behind a tomb for each Frost Bomb and break the tombs between bombs.',
            'Phase 3: damage her until your Mystic Buffet stacks get uncomfortable, hide behind the current tomb, come back.',
        ],
        'tank' => [
            'Face her away from the raid. Hold cooldowns for Frost Breath.',
            'Phase 3: two tanks alternate, the resting one hides behind a tomb to clear Mystic Buffet.',
        ],
        'healer' => [
            'With Unchained Magic: few casts, then a pause. Announce it so the others cover.',
            'Phase 3: healers need to drop stacks too. Alternate, never all at once.',
        ],
        'melee' => [
            'Watch your Chilled to the Bone stacks and stop attacking for a few seconds when they are high.',
            'Stand at her side to avoid both cleave and tail.',
        ],
        'ranged' => [
            'With Unchained Magic: cast two or three spells, stop, wait for the Backlash.',
            'Start on the Ice Tombs after each bomb, but leave the last one standing until the fourth bomb is gone.',
        ],
    ],
    'heroic' => 'Six tombs per air phase on 25-player. Unchained Magic Backlash also hits players near the caster, so marked casters stand apart.',
    'verify' => [
        'Flight times to and from the air position are movement driven and not in the script; the 110 s air phase cycle is.',
        'Heroic Backlash hitting nearby players is client knowledge, not in the script. Check in game.',
    ],
    'group' => [
        'all' => [
            'The main tank faces her away; in phase 3 both tanks alternate and the resting one clears Mystic Buffet behind a tomb.',
            'Two Frost Beacons in the air phase: two of your five go to their spots, the bots handle the positions.',
            'Frost resistance helps everyone: a paladin\'s Frost Resistance Aura or a shaman\'s Frost Resistance Totem.',
            'Unchained Magic punishes long chains of casts: healers who work with shields and heal-over-time spells (Discipline priest, restoration druid) cope best.',
            'Sixth player (healer): phase 3 needs healers who can step out to drop stacks in turns.',
        ],
        'tank' => [
            'Phase 3: hand her to the second tank when your Mystic Buffet stacks get high, then hide behind a tomb.',
        ],
    ],
];
