/*
 * This file is part of the AzerothCore Project. See AUTHORS file for Copyright information
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
 * more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program. If not, see <http://www.gnu.org/licenses/>.
 */

#include "CreatureScript.h"
#include "MapMgr.h"
#include "ObjectMgr.h"
#include "PassiveAI.h"
#include "Player.h"
#include "ScriptedCreature.h"
#include "SpellAuras.h"
#include "SpellScriptLoader.h"
#include "Vehicle.h"
#include "icecrown_citadel.h"
#include <random>

enum ScriptTexts
{
    SAY_ENTER_ZONE              = 0,
    SAY_AGGRO                   = 1,
    SAY_BONE_STORM              = 2,
    SAY_BONESPIKE               = 3,
    SAY_KILL                    = 4,
    SAY_DEATH                   = 5,
    SAY_BERSERK                 = 6,
    EMOTE_BONE_STORM            = 7,
};

enum Spells
{
    // Lord Marrowgar
    SPELL_BONE_SLICE            = 69055,
    SPELL_BONE_STORM            = 69076,
    SPELL_BONE_SPIKE_GRAVEYARD  = 69057,
    SPELL_COLDFLAME_NORMAL      = 69140,
    SPELL_COLDFLAME_BONE_STORM  = 72705,

    // Bone Spike
    SPELL_IMPALED               = 69065,
    SPELL_RIDE_VEHICLE          = 46598,

    // Coldflame
    SPELL_COLDFLAME_PASSIVE     = 69145,
    SPELL_COLDFLAME_SUMMON      = 69147,
};

enum Events
{
    EVENT_ENABLE_BONE_SLICE = 1,
    EVENT_SPELL_BONE_SPIKE_GRAVEYARD,
    EVENT_SPELL_COLDFLAME,
    EVENT_SPELL_COLDFLAME_BONE_STORM,
    EVENT_WARN_BONE_STORM,
    EVENT_BEGIN_BONE_STORM,
    EVENT_BONE_STORM_MOVE,
    EVENT_END_BONE_STORM,
    EVENT_ENRAGE,
};

enum Actions
{
    ACTION_CLEAR_SPIKE_IMMUNITIES = 1,
};

enum MiscData
{
    DATA_SPIKE_IMMUNE = 1,
};

uint32 const boneSpikeSummonId[3] = {69062, 72669, 72670};

struct BoneStormMoveTargetSelector
{
public:
    BoneStormMoveTargetSelector(Creature* source) : _source(source) { }
    bool operator()(Unit const* target) const
    {
        if (!target)
            return false;

        if (target->GetExactDist(_source) > 175.0f)
            return false;

        if (!target->IsPlayer())
            return false;

        if (target->GetPositionX() > -337.0f)
            return false;

        return target != _source->GetVictim();
    }

private:
    Creature const* _source;
};

struct boss_lord_marrowgar : public BossAI
{
public:
    boss_lord_marrowgar(Creature* creature) : BossAI(creature, DATA_LORD_MARROWGAR)
    {
        _introDone = false;
        _boneSlice = false;
    }

    bool _introDone;
    bool _boneSlice;
    ObjectGuid _lastBoneSliceTargets[3];

    void Reset() override
    {
        me->SetReactState(REACT_AGGRESSIVE);
        _Reset();
        events.ScheduleEvent(EVENT_ENABLE_BONE_SLICE, 10s);
        events.ScheduleEvent(EVENT_SPELL_BONE_SPIKE_GRAVEYARD, 10s, 15s);
        events.ScheduleEvent(EVENT_SPELL_COLDFLAME, 5s);
        events.ScheduleEvent(EVENT_WARN_BONE_STORM, 45s, 50s);
        events.ScheduleEvent(EVENT_ENRAGE, 10min);

        _boneSlice = false;

        for (uint8 i = 0; i < 3; ++i)
            _lastBoneSliceTargets[i].Clear();

        instance->SetData(DATA_BONED_ACHIEVEMENT, uint32(true));
    }

    void JustEngagedWith(Unit* /*who*/) override
    {
        Talk(SAY_AGGRO);
        me->setActive(true);
        DoZoneInCombat();
        instance->SetBossState(DATA_LORD_MARROWGAR, IN_PROGRESS);
    }

    void SetGUID(ObjectGuid const& guid, int32 id) override
    {
        if (id != DATA_SPIKE_IMMUNE)
            return;

        for (ObjectGuid& immuneGuid : _lastBoneSliceTargets)
            if (!immuneGuid)
            {
                immuneGuid = guid;
                break;
            }
    }

    void DoAction(int32 action) override
    {
        if (action != ACTION_CLEAR_SPIKE_IMMUNITIES)
            return;

        for (ObjectGuid& immuneGuid : _lastBoneSliceTargets)
            immuneGuid.Clear();
    }

    ObjectGuid GetGUID(int32 id) const override
    {
        if (id >= 0 && id <= 2)
            return _lastBoneSliceTargets[id];

        return ObjectGuid::Empty;
    }

    void UpdateAI(uint32 diff) override
    {
        if (!UpdateVictim())
            return;

        events.Update(diff);

        if (me->HasUnitState(UNIT_STATE_CASTING))
            return;

        switch (events.ExecuteEvent())
        {
            case 0:
                break;
            case EVENT_ENABLE_BONE_SLICE:
                _boneSlice = true;
                break;
            case EVENT_SPELL_BONE_SPIKE_GRAVEYARD:
                {
                    bool a = me->HasAura(SPELL_BONE_STORM);
                    if (IsHeroic() || !a)
                        me->CastSpell(me, SPELL_BONE_SPIKE_GRAVEYARD, a);
                    events.Repeat(15s, 20s);
                }
                break;
            case EVENT_SPELL_COLDFLAME:
                if (!me->HasAura(SPELL_BONE_STORM))
                    me->CastSpell((Unit*)nullptr, SPELL_COLDFLAME_NORMAL, false);
                events.Repeat(5s);
                break;
            case EVENT_SPELL_COLDFLAME_BONE_STORM:
                me->CastSpell(me, SPELL_COLDFLAME_BONE_STORM, false);
                break;
            case EVENT_WARN_BONE_STORM:
                _boneSlice = false;
                Talk(EMOTE_BONE_STORM);
                Talk(SAY_BONE_STORM);
                me->FinishSpell(CURRENT_MELEE_SPELL, false);
                me->CastSpell(me, SPELL_BONE_STORM, false);
                me->SetReactState(REACT_PASSIVE); // to prevent chasing another target on UpdateVictim()
                me->GetMotionMaster()->MoveIdle();
                me->GetMotionMaster()->MovementExpired();
                events.Repeat(90s, 95s);
                events.ScheduleEvent(EVENT_BEGIN_BONE_STORM, 3050ms);
                break;
            case EVENT_BEGIN_BONE_STORM:
                {
                    uint32 _boneStormDuration = RAID_MODE<uint32>(20000, 30000, 20000, 30000);
                    if (Aura* pStorm = me->GetAura(SPELL_BONE_STORM))
                        pStorm->SetDuration(int32(_boneStormDuration));
                    events.ScheduleEvent(EVENT_BONE_STORM_MOVE, 0ms);
                    events.ScheduleEvent(EVENT_END_BONE_STORM, Milliseconds(_boneStormDuration + 1));
            }
                break;
            case EVENT_BONE_STORM_MOVE:
                {
                    if (me->GetMotionMaster()->GetCurrentMovementGeneratorType() == POINT_MOTION_TYPE)
                    {
                        events.Repeat(1ms);
                        break;
                    }
                    events.Repeat(5s);
                    std::list<Unit*> targets;
                    SelectTargetList(targets, Is25ManRaid() ? 2 : 1, SelectTargetMethod::MaxDistance, 0, BoneStormMoveTargetSelector(me));

                    Unit* unit = nullptr;
                    if (!targets.empty())
                        unit = targets.size() == 1 ? targets.front() : Acore::Containers::SelectRandomContainerElement(targets);
                    else if ((unit = SelectTarget(SelectTargetMethod::MaxThreat, 0, 175.0f, true)))
                    {
                        if (unit->GetPositionX() > -337.0f)
                        {
                            EnterEvadeMode();
                            return;
                        }
                    }

                    if (unit)
                        me->GetMotionMaster()->MoveCharge(unit->GetPositionX(), unit->GetPositionY(), unit->GetPositionZ(), 25.0f, 1337);
                    break;
                }
                break;
            case EVENT_END_BONE_STORM:
                me->StopMoving();
                me->GetMotionMaster()->MovementExpired();
                me->SetReactState(REACT_AGGRESSIVE);
                DoStartMovement(me->GetVictim());
                events.CancelEvent(EVENT_BONE_STORM_MOVE);
                events.ScheduleEvent(EVENT_ENABLE_BONE_SLICE, 10s);
                if (!IsHeroic())
                    events.RescheduleEvent(EVENT_SPELL_BONE_SPIKE_GRAVEYARD, 15s, 20s);
                break;
            case EVENT_ENRAGE:
                me->CastSpell(me, SPELL_BERSERK, true);
                Talk(SAY_BERSERK);
                break;
        }

        if (me->HasAura(SPELL_BONE_STORM))
            return;

        if (_boneSlice && !me->GetCurrentSpell(CURRENT_MELEE_SPELL))
            DoCastVictim(SPELL_BONE_SLICE);

        DoMeleeAttackIfReady();
    }

    void MovementInform(uint32 type, uint32 id) override
    {
        if (type != POINT_MOTION_TYPE || id != 1337)
            return;

        events.ScheduleEvent(EVENT_SPELL_COLDFLAME_BONE_STORM, 0ms);
    }

    void JustDied(Unit* /*killer*/) override
    {
        Talk(SAY_DEATH);
        _JustDied();
    }

    void JustReachedHome() override
    {
        _JustReachedHome();
        instance->SetBossState(DATA_LORD_MARROWGAR, FAIL);
    }

    void KilledUnit(Unit* victim) override
    {
        if (victim->IsPlayer())
            Talk(SAY_KILL);
    }

    void MoveInLineOfSight(Unit* who) override
    {
        if (!_introDone && me->IsAlive() && who->IsPlayer() && me->GetExactDist2dSq(who) <= 10000.0f) // 100*100, moveinlineofsight limited to 60yd anyway
        {
            Talk(SAY_ENTER_ZONE);
            _introDone = true;
        }

        BossAI::MoveInLineOfSight(who);
    }

    bool CanAIAttack(Unit const* target) const override
    {
        return target->GetPositionX() < -337.0f; // main gate
    }
};

class npc_coldflame : public CreatureScript
{
public:
    npc_coldflame() : CreatureScript("npc_coldflame") { }

    struct npc_coldflameAI : public NullCreatureAI
    {
        npc_coldflameAI(Creature* creature) : NullCreatureAI(creature)
        {
        }

        EventMap events;

        void IsSummonedBy(WorldObject* /*summoner*/) override
        {
            events.ScheduleEvent(1, 450ms);
            events.ScheduleEvent(2, 12s);
            me->m_positionZ = 42.5f;
        }

        void UpdateAI(uint32 diff) override
        {
            events.Update(diff);

            switch (events.ExecuteEvent())
            {
                case 0:
                    break;
                case 1:
                    {
                        me->m_positionZ = 42.5f;
                        me->DisableSpline();
                        me->CastSpell(me, SPELL_COLDFLAME_SUMMON, true);
                        float nx = me->GetPositionX() + 5.0f * cos(me->GetOrientation());
                        float ny = me->GetPositionY() + 5.0f * std::sin(me->GetOrientation());
                        if (!me->IsWithinLOS(nx, ny, 42.5f))
                        {
                            break;
                        }
                        me->NearTeleportTo(nx, ny, 42.5f, me->GetOrientation());
                        events.Repeat(450ms);
                    }
                    break;
                case 2:
                    events.Reset();
                    break;
            }
        }
    };

    CreatureAI* GetAI(Creature* creature) const override
    {
        return GetIcecrownCitadelAI<npc_coldflameAI>(creature);
    }
};
