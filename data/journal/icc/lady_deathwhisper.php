<?php

return [
    'summary' => 'Phase 1: she stands still behind a Mana Barrier while cultists spawn; burn her mana. Phase 2: the barrier is gone, she is tanked, interrupted and her shades are kited.',
    'phases' => [
        [
            'name' => 'Phase 1: Mana Barrier',
            'trigger' => 'Pull',
            'abilities' => [
                [
                    'spell' => 70842, 'important' => true,
                    'text' => 'All damage to her drains mana instead of health. Phase 2 starts when the mana is gone. She does not move in this phase.',
                ],
                [
                    'name' => 'Cultist wave', 'icon' => 'Interface\\Icons\\Spell_Shadow_AnimateDead', 'important' => true,
                    'text' => 'Three cultists spawn from one side (seven from both sides and the back on 25-player). Fanatics are melee, Adherents are casters. Kill them before the next wave.',
                    'heroic' => 'Waves come every 45 s instead of 60 s.',
                    'timer' => 'EVENT_SUMMON_WAVE_P1',
                ],
                [
                    'spell' => 70900, 'roles' => ['tank', 'melee'], 'important' => true,
                    'text' => 'She empowers one living cultist. A transformed Fanatic hits very hard: the tank kites it while it is slowed and killed.',
                    'timer' => 'EVENT_EMPOWER_CULTIST',
                ],
                [
                    'spell' => 70901, 'roles' => ['ranged', 'healer'],
                    'text' => 'The other outcome of the same empower: an Adherent whose spells hit an area and cannot be interrupted. Kill it first.',
                ],
                [
                    'spell' => 70903,
                    'text' => 'Third outcome: the cultist blows itself up (4 s cast, move away) and rises again 6 s later. Reanimated Fanatics are nearly immune to physical damage, reanimated Adherents to magic.',
                ],
                [
                    'spell' => 71001, 'important' => true,
                    'text' => 'Green circle under a random player for 10 s. Move out. Continues in phase 2.',
                    'timer' => 'EVENT_SPELL_DEATH_AND_DECAY',
                ],
                [
                    'spell' => 71289,
                    'text' => 'Mind control for 12 s on one player (three on 25-player heroic). Not used on 10-player normal. Crowd control the victim, do not kill it. Continues in phase 2.',
                    'timer' => 'EVENT_SPELL_DOMINATE_MIND_25',
                ],
                [
                    'spell' => 26662,
                    'text' => 'Hard enrage after 10 minutes.',
                    'timer' => 'EVENT_BERSERK',
                ],
            ],
        ],
        [
            'name' => 'Phase 2: Barrier down',
            'trigger' => 'Her mana reaches zero',
            'abilities' => [
                [
                    'spell' => 71420, 'roles' => ['tank', 'melee', 'ranged'], 'important' => true,
                    'text' => '2 s cast on the tank that hits hard. Interrupt every one.',
                    'timer' => ['event' => 'EVENT_SPELL_FROSTBOLT', 'first' => 320, 'firstNote' => 'after phase 2 starts'],
                ],
                [
                    'spell' => 72905, 'roles' => ['healer'],
                    'text' => 'Instant frost damage and a slow on everyone nearby.',
                    'timer' => ['event' => 'EVENT_SPELL_FROSTBOLT_VOLLEY', 'first' => 321, 'firstNote' => 'after phase 2 starts'],
                ],
                [
                    'spell' => 71204, 'roles' => ['tank'], 'important' => true,
                    'text' => 'Stacks on the current tank and cuts its threat. The second tank taunts after a few stacks.',
                    'heroic' => 'She is immune to taunt: the second tank has to build threat before the first one loses it.',
                    'timer' => ['event' => 'EVENT_SPELL_TOUCH_OF_INSIGNIFICANCE', 'first' => 322, 'firstNote' => 'after phase 2 starts'],
                ],
                [
                    // 71426 is the summon the combat log shows (and what DBM keys its timer on); the script casts 71363, which is not logged.
                    'spell' => 71426, 'name' => 'Vengeful Shade', 'important' => true,
                    'text' => 'One shade (two on 25-player, three on 25-player heroic) appears, picks a player after 2 s and explodes when it reaches that player. Run from your shade; it disappears after 30 s.',
                    'timer' => ['event' => 'EVENT_SPELL_SUMMON_SHADE', 'first' => 323, 'firstNote' => 'after phase 2 starts'],
                ],
                [
                    'name' => 'Cultist wave (phase 2)', 'icon' => 'Interface\\Icons\\Spell_Shadow_AnimateDead', 'heroicOnly' => true,
                    'text' => 'Heroic only: adds keep coming, one on 10-player, three on 25-player.',
                    'timer' => ['event' => 'EVENT_SUMMON_WAVE_P2', 'first' => 328, 'firstNote' => 'after phase 2 starts'],
                ],
            ],
        ],
    ],
    'strategy' => [
        'general' => [
            'Phase 1: adds first, then her mana. Leave Death and Decay.',
            'Empowered or transformed cultists have priority; move away from a cultist casting Dark Martyrdom.',
            'Phase 2: interrupt Frostbolt, run from shades, keep leaving Death and Decay.',
        ],
        'tank' => [
            'Phase 1: pick up the Fanatics; kite a transformed one instead of tanking it.',
            'Phase 2: tank her where she stands and swap on Touch of Insignificance.',
        ],
        'healer' => [
            'Phase 1 damage is on whoever holds the adds and on players in Death and Decay.',
            'Phase 2: Frostbolt Volley hits the whole raid every 13-15 s.',
        ],
        'melee' => [
            'Kill Adherents, also the reanimated ones: they shrug off magic.',
            'Phase 2: you are the interrupt rotation for Frostbolt.',
        ],
        'ranged' => [
            'Kill Fanatics from range, above all transformed and reanimated ones: they shrug off physical damage.',
            'With no add alive, drain her mana.',
        ],
    ],
    'heroic' => 'Waves come faster in phase 1 and continue in phase 2. She cannot be taunted in phase 2. Dominate Mind is also used on 10-player.',
    'group' => [
        'setup' => ['ot' => 'damage'],
        'setupSize' => 10,
        'all' => [
            'On 10-player one tank is enough: it picks up the cultists in phase 1 and holds her in phase 2.',
            'Without a second tank nobody can take over on Touch of Insignificance: damage dealers ease off when the stacks on the tank build up.',
            'Frostbolt has to be interrupted. Classes with an interrupt: shaman (Wind Shear), death knight (Mind Freeze), mage (Counterspell), rogue (Kick) and warrior (Pummel). Paladins have none in this version of the game.',
            'Area damage clears the cultist waves fastest; a mage, warlock or death knight is a good extra damage dealer here.',
            'Heroic: Dominate Mind takes one of your players for a while. Crowd control (Polymorph, Hex, Fear) keeps the controlled player harmless.',
        ],
        'melee' => [
            'Interrupt Frostbolt if your class can; you stand closest to her.',
        ],
        'ranged' => [
            'If your class can interrupt, Frostbolt is yours; stay in range of her.',
        ],
    ],
];
