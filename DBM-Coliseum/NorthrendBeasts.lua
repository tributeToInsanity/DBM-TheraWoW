local mod	= DBM:NewMod("NorthrendBeasts", "DBM-Coliseum")
local L		= mod:GetLocalizedStrings()

local UnitExists, UnitGUID, UnitName = UnitExists, UnitGUID, UnitName
local GetSpellInfo = GetSpellInfo
local GetPlayerMapPosition, SetMapToCurrentZone = GetPlayerMapPosition, SetMapToCurrentZone

mod:SetRevision("20261028211808")
mod:SetCreatureID(34796, 35144, 34799, 34797)
mod:SetEncounterID(629)
mod:SetUsedIcons(1, 2, 3, 4, 5, 6, 7, 8)
mod:SetMinSyncRevision(20220925000000)
mod:SetMinCombatTime(30)
mod:SetBossHPInfoToHighest()
mod:RegisterCombat("combat")
mod:SetWipeTime(25) --Temporary band-aid, because you lose combat on AC during an encounter...

mod:RegisterEvents(
	"CHAT_MSG_MONSTER_YELL"
)
mod:RegisterEventsInCombat(
	"SPELL_CAST_START 66313 66330 67647 67648 67649 66794 67644 67645 67646 66821 66818 66901 67615 67616 67617 66902 67627 67628 67629 66936 66948 66947 66949",
	"SPELL_CAST_SUCCESS 66331 67477 67478 67479 67641 66883 67642 67643 66824 67612 67613 67614 66879 67624 67625 67626 66689 67650 67651 67652 67345 67663 67664 67665",
	"SPELL_AURA_APPLIED 67477 66331 67478 67479 67657 66759 67658 67659 66823 67618 67619 67620 66869 66758 66636 68335",
	"SPELL_AURA_APPLIED_DOSE 67477 66331 67478 67479 66636",
	"SPELL_AURA_REMOVED 66869",
	"SPELL_DAMAGE 66320 67472 67473 67475 66317 66881 67638 67639 67640",
	"SPELL_MISSED 66320 67472 67473 67475 66317 66881 67638 67639 67640",
	"CHAT_MSG_RAID_BOSS_EMOTE",
	"UNIT_DIED",
	"UNIT_SPELLCAST_START"
)

local gormok = L.Gormok
local dreadscale = L.Dreadscale
local acidmaw = L.Acidmaw
local icehowl = L.Icehowl

local GetTime = GetTime
local introTime = 0 -- time of the Gormok intro yell
-- AC: instance_trial_of_the_crusader.cpp:465 + :493. Gormok is summoned 12.8 s after the intro yell and attacks
-- 11.35 s later. The raid is put in combat when the gate opens (:482), before Gormok attacks, so DBM's own pull
-- time can be late; everything of stage one is timed from the yell where it was seen.
local GORMOK_ATTACK = 24.15

-- General
local enrageTimer			= mod:NewBerserkTimer(520) -- AC: instance_trial_of_the_crusader.cpp:503, heroic only, 520 s after Gormok attacks
local timerCombatStart		= mod:NewCombatTimer(24.2) -- AC: instance_trial_of_the_crusader.cpp:465 + :493. Was 23.
local timerNextBoss			= mod:NewTimer(150, "TimerNextBoss", 2457, nil, nil, 1) -- AC: instance_trial_of_the_crusader.cpp:501/:502, heroic only, 150 s / 340 s after Gormok attacks

mod:AddRangeFrameOption("10")

-- Stage One: Gormok the Impaler
mod:AddTimerLine(DBM_CORE_L.SCENARIO_STAGE:format(1)..": "..gormok)
local warnImpaleOn			= mod:NewStackAnnounce(66331, 2, nil, "Tank|Healer")
local warnFireBomb			= mod:NewSpellAnnounce(66317, 3, nil, false)
local WarningSnobold		= mod:NewAnnounce("WarningSnobold", 4)

local specWarnImpale3		= mod:NewSpecialWarningStack(66331, nil, 3, nil, nil, 1, 6)
local specWarnAnger3		= mod:NewSpecialWarningStack(66636, "Tank|Healer", 3, nil, nil, 1, 6)
local specWarnGTFO			= mod:NewSpecialWarningGTFO(66317, nil, nil, nil, 1, 8)
local specWarnSilence		= mod:NewSpecialWarningSpell(66330, "SpellCaster")
local specWarnStompPreWarn	= mod:NewSpecialWarningPreWarn(66330, "SpellCaster", 3, nil, nil, 1, 2)

local timerNextStomp		= mod:NewCDTimer(21, 66330, nil, nil, nil, 2, nil, DBM_COMMON_L.INTERRUPT_ICON, nil, mod:IsSpellCaster() and 3 or nil, 3) -- AC: boss_northrend_beasts.cpp:450. Was "v20-25".
local timerImpaleCD			= mod:NewCDTimer(11, 66331, nil, "Tank|Healer", nil, 5, nil, DBM_COMMON_L.TANK_ICON, true) -- AC: boss_northrend_beasts.cpp:443. Was "v9-10".
local timerRisingAnger		= mod:NewCDTimer(21, 66636, nil, nil, nil, 1, nil, nil, true) -- AC: boss_northrend_beasts.cpp:479 (a Snobold is picked every 21 s). Was "v16-24".

local soundAuraMastery		= mod:NewSound(66330, "soundConcAuraMastery")

-- Stage Two: Acidmaw & Dreadscale
mod:AddTimerLine(DBM_CORE_L.SCENARIO_STAGE:format(2)..": "..dreadscale.." & "..acidmaw)
local warnSlimePool			= mod:NewSpellAnnounce(66883, 2, nil, "Melee")
local warnToxin				= mod:NewTargetAnnounce(66823, 3)
local warnBile				= mod:NewTargetAnnounce(66869, 3)
local warnEnrageWorm		= mod:NewSpellAnnounce(68335, 3)

local specWarnToxin			= mod:NewSpecialWarningMoveTo(66823, nil, nil, nil, 1, 2)
local specWarnBile			= mod:NewSpecialWarningYou(66869, nil, nil, nil, 1, 2)

local timerSubmerge			= mod:NewCDTimer("v45-50", 66948, nil, nil, nil, 6, "Interface\\AddOns\\DBM-Core\\textures\\CryptFiendBurrow.blp") -- AC: boss_northrend_beasts.cpp:730. Was 45.
local timerEmerge			= mod:NewNextTimer(10, 66947, nil, nil, nil, 6, "Interface\\AddOns\\DBM-Core\\textures\\CryptFiendUnBurrow.blp") -- AC: about 7-15 s, it depends on how far the worm burrows (boss_northrend_beasts.cpp:810-835). TODO verify
local timerSweepCD			= mod:NewCDTimer("v17-18", 66794, nil, "Melee", nil, 3, nil, nil, true) -- AC: boss_northrend_beasts.cpp:857. Was "v15-30".
local timerAcidicSpewCD		= mod:NewCDTimer(22, 66819, nil, "Tank", 2, 5, nil, DBM_COMMON_L.TANK_ICON, true) -- AC: boss_northrend_beasts.cpp:866
local timerMoltenSpewCD		= mod:NewCDTimer(22, 66820, nil, "Tank", 2, 5, nil, DBM_COMMON_L.TANK_ICON, true) -- AC: boss_northrend_beasts.cpp:866
local timerParalyticSprayCD	= mod:NewCDTimer("v17-18", 66901, nil, nil, nil, 3, nil, nil, true) -- AC: boss_northrend_beasts.cpp:851 (Acidmaw). Was 20.
local timerBurningSprayCD	= mod:NewCDTimer("v22-23", 66902, nil, nil, nil, 3, nil, nil, true) -- AC: boss_northrend_beasts.cpp:853 (Dreadscale). Was 20.
local timerParalyticBiteCD	= mod:NewCDTimer(16, 66824, nil, "Melee", nil, 3, nil, nil, true) -- AC: boss_northrend_beasts.cpp:862
local timerBurningBiteCD	= mod:NewCDTimer(16, 66879, nil, "Melee", nil, 3, nil, nil, true) -- AC: boss_northrend_beasts.cpp:862
local timerSlimePoolCD		= mod:NewCDTimer(13, 66883, nil, "Melee", nil, 3) -- AC: boss_northrend_beasts.cpp:870. Was 12.

mod:AddSetIconOption("SetIconOnBileTarget", 66869, false, 0, {1, 2, 3, 4, 5, 6, 7, 8})

-- Stage Three: Icehowl
mod:AddTimerLine(DBM_CORE_L.SCENARIO_STAGE:format(3)..": "..icehowl)
local warnBreath			= mod:NewSpellAnnounce(66689, 2)
local warnRage				= mod:NewSpellAnnounce(66759, 3)
local warnCharge			= mod:NewTargetNoFilterAnnounce(52311, 4)

local specWarnCharge		= mod:NewSpecialWarningRun(52311, nil, nil, nil, 4, 2)
local specWarnChargeNear	= mod:NewSpecialWarningClose(52311, nil, nil, nil, 3, 2)
local specWarnFrothingRage	= mod:NewSpecialWarningDispel(66759, "RemoveEnrage", nil, nil, 1, 2)

local timerBreath			= mod:NewCastTimer(5, 66689, nil, nil, nil, 3) -- 5s channel on a random target
local timerBreathCD			= mod:NewCDTimer("v20-30", 66689, nil, nil, nil, 3)
local timerStaggeredDaze	= mod:NewBuffActiveTimer(15, 66758, nil, nil, nil, 5, nil, DBM_COMMON_L.DAMAGE_ICON)
local timerNextCrash		= mod:NewCDTimer("v32-52", 66683, nil, nil, nil, 2, nil, DBM_COMMON_L.MYTHIC_ICON)
local timerWhirlCD			= mod:NewCDTimer(16, 67345, nil, "Melee", nil, 2, nil, nil, true) -- AC: boss_northrend_beasts.cpp:1179

mod:AddSetIconOption("SetIconOnChargeTarget", 52311, true, 0, {8})
mod:AddBoolOption("ClearIconsOnIceHowl", true)
mod:AddBoolOption("IcehowlArrow")

mod:GroupSpells(66902, 66869)--Burning Spray with Burning Bile
mod:GroupSpells(66901, 66823)--Paralytic Spray with Toxic Bile
mod:GroupSpells(52311, 66758, 66759)--Furious Charge, Staggering Daze, and Frothing Rage

local bileName = DBM:GetSpellInfo(66869)
local phases = {}
mod.vb.burnIcon = 1
mod.vb.DreadscaleActive = true -- Dreadscale is the mobile worm, Acidmaw the stationary one
mod.vb.DreadscaleDead = false
mod.vb.AcidmawDead = false

local function updateHealthFrame(phase)
	if phases[phase] then
		return
	end
	phases[phase] = true
	mod.vb.phase = phase
	if phase == 1 then
		DBM.BossHealth:Clear()
		DBM.BossHealth:AddBoss(34796, gormok)
	elseif phase == 2 then
		DBM.BossHealth:AddBoss(35144, acidmaw)
		DBM.BossHealth:AddBoss(34799, dreadscale)
	elseif phase == 3 then
		DBM.BossHealth:AddBoss(34797, icehowl)
	end
end

local function isBuffOwner(uId, spellId)
	if not uId and not spellId then return end
	local _, _, _, _, _, _, _, unitCaster = DBM:UnitBuff(uId, spellId)
	if unitCaster == uId then
		return true
	else
		return false
	end
end

function mod:OnCombatStart(delay)
	table.wipe(phases)
	self.vb.burnIcon = 1
	self.vb.DreadscaleActive = true
	self.vb.DreadscaleDead = false
	self.vb.AcidmawDead = false
	self:SetStage(1)
	-- Seconds since Gormok attacked; negative while he still walks in.
	local elapsed = delay
	if introTime > 0 and GetTime() - introTime < 90 then
		elapsed = GetTime() - introTime - GORMOK_ATTACK
	end
	local stompWarn = 13 - elapsed -- 3 s before the first Staggering Stomp
	if stompWarn > 0 then
		specWarnStompPreWarn:Schedule(stompWarn)
		if self.Options.soundConcAuraMastery and isBuffOwner("player", 19746) then -- Concentration Aura Mastery by a Paladin will negate the interrupt effect of Staggering Stomp
			soundAuraMastery:Schedule(stompWarn, "Interface\\AddOns\\DBM-Core\\sounds\\PlayerAbilities\\AuraMastery.ogg")
		else
			specWarnStompPreWarn:ScheduleVoice(stompWarn, "silencesoon")
		end
	end
	if self:IsHeroic() then
		timerNextBoss:Start(150 - elapsed) -- AC: instance_trial_of_the_crusader.cpp:501. Was counted from the intro yell.
		enrageTimer:Start(520 - elapsed) -- AC: instance_trial_of_the_crusader.cpp:503. Was counted from the intro yell.
	end
	timerRisingAnger:Start(23.5 - elapsed) -- AC: boss_northrend_beasts.cpp:414 (first Snobold picked after 21 s) + 2.5 s Jump to Hand (:472, :519). Was "v18-26".
	timerNextStomp:Start(16 - elapsed) -- AC: boss_northrend_beasts.cpp:413. Was 15.
	timerImpaleCD:Start(11 - elapsed) -- AC: boss_northrend_beasts.cpp:412. Was 9.8.
	updateHealthFrame(1)
end

function mod:OnCombatEnd()
	if self.Options.RangeFrame then
		DBM.RangeCheck:Hide()
	end
end

-- AC: boss_northrend_beasts.cpp:716 (ScheduleEvents). The script schedules a worm's abilities when it engages and
-- every time it has emerged. Sweep and Slime Pool exist once: one worm is stationary, the other mobile.
local function startWormTimers(self, isAcidmaw, mobile)
	if isAcidmaw and self.vb.AcidmawDead or not isAcidmaw and self.vb.DreadscaleDead then
		return
	end
	if mobile then
		timerSlimePoolCD:Start("v15-16") -- AC: boss_northrend_beasts.cpp:729. Was 14.5.
		if isAcidmaw then
			timerParalyticBiteCD:Start(6) -- AC: boss_northrend_beasts.cpp:727
			timerAcidicSpewCD:Start(11) -- AC: boss_northrend_beasts.cpp:728
		else
			timerBurningBiteCD:Start(6) -- AC: boss_northrend_beasts.cpp:727
			timerMoltenSpewCD:Start(11) -- AC: boss_northrend_beasts.cpp:728
		end
	else
		timerSweepCD:Start("v16-18") -- AC: boss_northrend_beasts.cpp:723. Was 15-30.
		if isAcidmaw then
			timerParalyticSprayCD:Start("v8-10") -- AC: boss_northrend_beasts.cpp:720. Was 10.
		else
			timerBurningSprayCD:Start("v19-21") -- AC: boss_northrend_beasts.cpp:722. Was 15.
		end
	end
end

--These remain methods since they can't reverse schedule each other as local functions
-- Both worms are up. Called when they engage, when the first Emerge cast of a cycle is over, or as a fallback when
-- no Emerge cast was seen.
function mod:WormsEmerge()
	timerEmerge:Cancel()
	timerSubmerge:Start() -- AC: boss_northrend_beasts.cpp:730, each worm 45-50 s after it emerged; the first one takes the other along (:698)
	-- Fallback for a Submerge cast that does not reach the combat log: later than the script allows.
	self:UnscheduleMethod("WormsSubmergeFallback")
	self:ScheduleMethod(52, "WormsSubmergeFallback")
end

function mod:WormsSubmergeFallback()
	if self:AntiSpam(20, 2) then
		self:WormsSubmerge()
	end
end

function mod:WormsSubmerge()
	self:UnscheduleMethod("WormsSubmergeFallback")
	timerSubmerge:Cancel()
	timerEmerge:Start()
	timerSweepCD:Cancel()
	timerSlimePoolCD:Cancel()
	timerMoltenSpewCD:Cancel()
	timerParalyticSprayCD:Cancel()
	timerBurningBiteCD:Cancel()
	timerAcidicSpewCD:Cancel()
	timerBurningSprayCD:Cancel()
	timerParalyticBiteCD:Cancel()
	self.vb.DreadscaleActive = not self.vb.DreadscaleActive
	-- Fallback for Emerge casts that do not reach the combat log: both worms get their timers 12 s after the first
	-- one went down. TODO verify
	self:ScheduleMethod(12, "WormsEmergeFallback")
end

function mod:WormsEmergeFallback()
	self:WormsEmerge()
	startWormTimers(self, true, not self.vb.DreadscaleActive)
	startWormTimers(self, false, self.vb.DreadscaleActive)
end

-- One worm has finished its Emerge cast: the script schedules its abilities now.
function mod:WormEmerged(isAcidmaw, mobile)
	self:UnscheduleMethod("WormsEmergeFallback")
	self.vb.DreadscaleActive = isAcidmaw ~= mobile -- exactly one of them is mobile
	if self:AntiSpam(20, 3) then -- the first of the pair starts the next cycle
		self:WormsEmerge()
	end
	startWormTimers(self, isAcidmaw, mobile)
end

function mod:SPELL_CAST_START(args)
	local spellId = args.spellId
	if spellId == 66313 then									-- FireBomb (Impaler)
		warnFireBomb:Show()
	elseif args:IsSpellID(66330, 67647, 67648, 67649) then		-- Staggering Stomp
		timerNextStomp:Start()
		specWarnSilence:Show()
		specWarnStompPreWarn:Schedule(18) -- prewarn 3 sec before next (AC: 21 s, boss_northrend_beasts.cpp:450. Was 17.)
		if self.Options.soundConcAuraMastery and isBuffOwner("player", 19746) then -- Concentration Aura Mastery by a Paladin will negate the interrupt effect of Staggering Stomp
			soundAuraMastery:Schedule(18, "Interface\\AddOns\\DBM-Core\\sounds\\PlayerAbilities\\AuraMastery.ogg")
		else
			specWarnStompPreWarn:ScheduleVoice(18, "silencesoon")
		end
	elseif spellId == 66936 or spellId == 66948 then		-- Submerge (stationary / mobile worm)
		-- AC: boss_northrend_beasts.cpp:796. The other worm follows 1.5 s later (:698); one call covers both.
		if self:AntiSpam(20, 2) then
			self:WormsSubmerge()
		end
	elseif spellId == 66947 or spellId == 66949 then		-- Emerge (as the stationary / as the mobile worm)
		-- AC: boss_northrend_beasts.cpp:834. The abilities are scheduled 4.1 s / 3.65 s after the cast starts (:835).
		-- Upstream synchronised on the first Spit or Spew instead; the script no longer spews right after emerging (:728).
		local mobile = spellId == 66949
		self:ScheduleMethod(mobile and 3.65 or 4.1, "WormEmerged", self:GetCIDFromGUID(args.sourceGUID) == 35144, mobile)
	elseif args:IsSpellID(66794, 67644, 67645, 67646) then		-- Sweep stationary worm
		timerSweepCD:Start()
	elseif spellId == 66821 then							-- Molten spew
		self.vb.DreadscaleActive = true -- only the mobile worm spews
		timerMoltenSpewCD:Start()
	elseif spellId == 66818 then							-- Acidic Spew
		self.vb.DreadscaleActive = false
		timerAcidicSpewCD:Start()
	elseif args:IsSpellID(66901, 67615, 67616, 67617) then		-- Paralytic Spray
		self.vb.DreadscaleActive = true -- only the stationary worm sprays
		timerParalyticSprayCD:Start()
	elseif args:IsSpellID(66902, 67627, 67628, 67629) then		-- Burning Spray
		self.vb.DreadscaleActive = false
		self.vb.burnIcon = 1
		timerBurningSprayCD:Start()
	end
end

function mod:SPELL_CAST_SUCCESS(args)
	if args:IsSpellID(67641, 66883, 67642, 67643) then			-- Slime Pool Cloud Spawn
		warnSlimePool:Show()
		timerSlimePoolCD:Start()
	elseif args:IsSpellID(66824, 67612, 67613, 67614) then		-- Paralytic Bite
		timerParalyticBiteCD:Start()
	elseif args:IsSpellID(66879, 67624, 67625, 67626) then		-- Burning Bite
		timerBurningBiteCD:Start()
	elseif args:IsSpellID(66331, 67477, 67478, 67479) then		-- Impale (cast, since the aura only refreshes at max stacks)
		timerImpaleCD:Start()
	elseif args:IsSpellID(66689, 67650, 67651, 67652) then		-- Arctic Breath
		timerBreath:Start()
		timerBreathCD:Start()
		warnBreath:Show()
	elseif args:IsSpellID(67345, 67663, 67664, 67665) then		-- Whirl
		timerWhirlCD:Start()
	end
end

function mod:SPELL_AURA_APPLIED(args)
	local spellId = args.spellId
	if args:IsSpellID(67477, 66331, 67478, 67479) then	-- Impale
		warnImpaleOn:Show(args.destName, 1)
	elseif args:IsSpellID(67657, 66759, 67658, 67659) then	-- Frothing Rage
		timerBreathCD:Start("v5-8") -- AC: boss_northrend_beasts.cpp:1148/:1264, 5-8 s after the trample
		timerWhirlCD:Start("v2-5") -- AC: boss_northrend_beasts.cpp:1147/:1263
		timerNextCrash:Start("v32-52") -- AC: boss_northrend_beasts.cpp:1149/:1265, jump to the middle 30-50 s after the trample, Massive Crash ~2.3 s later
		warnRage:Show()
		specWarnFrothingRage:Show()
		specWarnFrothingRage:Play("trannow")
	elseif args:IsSpellID(66823, 67618, 67619, 67620) then	-- Paralytic Toxin
		warnToxin:CombinedShow(0.3, args.destName)
		if args:IsPlayer() then
			specWarnToxin:Show(bileName)
			specWarnToxin:Play("targetyou")
		end
	elseif spellId == 66869 then	-- Burning Bile
		warnBile:CombinedShow(0.3, args.destName)
		if args:IsPlayer() then
			specWarnBile:Show()
			specWarnBile:Play("targetyou")
		end
		if self.Options.SetIconOnBileTarget and self.vb.burnIcon < 9 then
			self:SetIcon(args.destName, self.vb.burnIcon)
			self.vb.burnIcon = self.vb.burnIcon + 1
		end
	elseif spellId == 66758 then	-- Staggered Daze
		timerStaggeredDaze:Start()
		-- AC: boss_northrend_beasts.cpp:1139-1142. The abilities resume as the 15 s daze fades. Upstream added the
		-- 15 s to the values after a trample, which was the script before.
		timerBreathCD:Start("v15-16") -- AC: boss_northrend_beasts.cpp:1141. Was "v5-8" started when the daze faded.
		timerWhirlCD:Start("v15-16") -- AC: boss_northrend_beasts.cpp:1140
		timerNextCrash:Start("v46.3-49.3") -- AC: boss_northrend_beasts.cpp:1142, jump to the middle after 44-47 s, Massive Crash ~2.3 s later. Was "v47-67".
	elseif spellId == 66636 then	-- Rising Anger
		WarningSnobold:Show(args.destName)
		timerRisingAnger:Start()
	elseif spellId == 68335 then	-- Enrage
		warnEnrageWorm:Show()
	end
end

function mod:SPELL_AURA_APPLIED_DOSE(args)
	if args:IsSpellID(67477, 66331, 67478, 67479) then	-- Impale
		local amount = args.amount or 1
		if (amount >= 3) or (amount >= 2 and self:IsHeroic()) then
			if args:IsPlayer() then
				specWarnImpale3:Show(amount)
				specWarnImpale3:Play("stackhigh")
			else
				warnImpaleOn:Show(args.destName, amount)
			end
		end
	elseif args.spellId == 66636 then	-- Rising Anger
		local amount = args.amount or 1
		WarningSnobold:Show(args.destName)
		timerRisingAnger:Start()
		if amount >= 4 then
			specWarnAnger3:Show(amount)
			specWarnAnger3:Play("stackhigh")
		end
	end
end

function mod:SPELL_AURA_REMOVED(args)
	local spellId = args.spellId
	if spellId == 66869 then
		if self.Options.SetIconOnBileTarget then
			self:SetIcon(args.destName, 0)
		end
	end
end

function mod:SPELL_DAMAGE(_, _, _, destGUID, _, _, spellId, spellName)
	if ((spellId == 66320 or spellId == 67472 or spellId == 67473 or spellId == 67475 or spellId == 66317) or (spellId == 66881 or spellId == 67638 or spellId == 67639 or spellId == 67640)) and destGUID == UnitGUID("player") and self:AntiSpam(3, 1) then	-- Fire Bomb (66317 is impact damage, not avoidable but leaving in because it still means earliest possible warning to move. Other 4 are tick damage from standing in it) // Slime Pool
		specWarnGTFO:Show(spellName)
		specWarnGTFO:Play("watchfeet")
	end
end
mod.SPELL_MISSED = mod.SPELL_DAMAGE

function mod:CHAT_MSG_RAID_BOSS_EMOTE(msg, _, _, _, target)
	if (msg:match(L.Charge) or msg:find(L.Charge)) and target then
		target = DBM:GetUnitFullName(target)
		warnCharge:Show(target)
		if self.Options.ClearIconsOnIceHowl then
			self:ClearIcons()
		end
		if target == UnitName("player") then
			specWarnCharge:Show()
			specWarnCharge:Play("justrun")
			if self.Options.PingCharge then
				Minimap:PingLocation()
			end
		elseif self:CheckNearby(11, target) then
			specWarnChargeNear:Show(target)
			specWarnChargeNear:Play("runaway")
		end
		if self.Options.IcehowlArrow then
			local uId = DBM:GetRaidUnitId(target)
			local x, y = GetPlayerMapPosition(uId)
			if x == 0 and y == 0 then
				SetMapToCurrentZone()
				x, y = GetPlayerMapPosition(uId)
			end
			DBM.Arrow:ShowRunAway(x, y, 12, 5)
		end
		if self.Options.SetIconOnChargeTarget then
			self:SetIcon(target, 8, 5)
		end
	end
end

function mod:CHAT_MSG_MONSTER_YELL(msg)
	if msg == L.CombatStart or msg:find(L.CombatStart) then
		introTime = GetTime()
		timerCombatStart:Start()
	elseif msg == L.Phase2 or msg:find(L.Phase2) then
		self:SetStage(2)
		self.vb.DreadscaleActive = true
		-- AC: instance_trial_of_the_crusader.cpp:516. Both worms attack 14.8 s after the yell and get their abilities
		-- scheduled right then (boss_northrend_beasts.cpp:743). Was 17, measured before the intro was retimed.
		self:ScheduleMethod(14.8, "WormsEmergeFallback")
		timerCombatStart:Start(14.8)
		timerNextBoss:Cancel()
		if self:IsHeroic() and introTime > 0 then
			timerNextBoss:Start(340 + GORMOK_ATTACK - (GetTime() - introTime)) -- AC: instance_trial_of_the_crusader.cpp:502, 340 s after Gormok attacked
		end
		updateHealthFrame(2)
		if self.Options.RangeFrame then
			DBM.RangeCheck:Show(10)
		end
	elseif msg == L.Phase3 or msg:find(L.Phase3) then
		updateHealthFrame(3)
		self:SetStage(3)
		-- AC: instance_trial_of_the_crusader.cpp:539. Icehowl attacks 11.3 s after the yell. Was 13.
		timerBreathCD:Start("v28.3-31.3") -- AC: boss_northrend_beasts.cpp:1096, 17-20 s after he attacks. Was "v30-33".
		timerWhirlCD:Start(27.3) -- AC: boss_northrend_beasts.cpp:1095, 16 s after he attacks
		timerNextCrash:Start(48.5) -- AC: boss_northrend_beasts.cpp:1097, jump to the middle 35 s after he attacks, Massive Crash ~2.2 s later. Was 50.2.
		self:UnscheduleMethod("WormsSubmergeFallback")
		self:UnscheduleMethod("WormsEmergeFallback")
		self:UnscheduleMethod("WormEmerged")
		timerCombatStart:Start(11.3)
		timerNextBoss:Cancel()
		timerSubmerge:Cancel()
		timerEmerge:Cancel()
		if self.Options.RangeFrame then
			DBM.RangeCheck:Hide()
		end
	end
end

function mod:UNIT_DIED(args)
	local cid = self:GetCIDFromGUID(args.destGUID)
	if cid == 34796 then
		specWarnStompPreWarn:Cancel()
		specWarnStompPreWarn:CancelVoice()
		soundAuraMastery:Cancel()
		timerNextStomp:Stop()
		timerImpaleCD:Stop()
		timerRisingAnger:Stop()
		DBM.BossHealth:RemoveBoss(cid) -- remove Gormok from the health frame
	elseif cid == 35144 then -- Acidmaw dead
		self.vb.AcidmawDead = true
		timerParalyticSprayCD:Cancel()
		timerParalyticBiteCD:Cancel()
		timerAcidicSpewCD:Cancel()
		if self.vb.DreadscaleActive then
			timerSweepCD:Cancel()
		else
			timerSlimePoolCD:Cancel()
		end
		if self.vb.DreadscaleDead then
			timerNextBoss:Cancel()
			DBM.BossHealth:RemoveBoss(35144)
			DBM.BossHealth:RemoveBoss(34799)
		end
	elseif cid == 34799 then -- Dreadscale dead
		self.vb.DreadscaleDead = true
		timerBurningSprayCD:Cancel()
		timerBurningBiteCD:Cancel()
		timerMoltenSpewCD:Cancel()
		if self.vb.DreadscaleActive then
			timerSlimePoolCD:Cancel()
		else
			timerSweepCD:Cancel()
		end
		if self.vb.AcidmawDead then
			timerNextBoss:Cancel()
			DBM.BossHealth:RemoveBoss(35144)
			DBM.BossHealth:RemoveBoss(34799)
		end
	elseif cid == 34797 then
		DBM:EndCombat(self)
	end
end

function mod:UNIT_SPELLCAST_START(_, spellName)
	if spellName == GetSpellInfo(66683) then -- Massive Crash
		self:SendSync("MassiveCrash")
	end
end

function mod:OnSync(msg)
	if msg == "MassiveCrash" and self:IsInCombat() then
		timerBreathCD:Cancel()
		timerNextCrash:Cancel()
		timerWhirlCD:Cancel() -- AC: boss_northrend_beasts.cpp:1192, the jump clears all events
	end
end
