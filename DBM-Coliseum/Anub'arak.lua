local mod	= DBM:NewMod("Anub'arak_Coliseum", "DBM-Coliseum")
local L		= mod:GetLocalizedStrings()

local CancelUnitBuff = CancelUnitBuff
local GetSpellInfo = GetSpellInfo

mod:SetRevision("20261105120000")
mod:SetCreatureID(34564)
mod:SetEncounterID(645)
mod:SetUsedIcons(1, 2, 3, 4, 5, 8)
mod:SetMinSyncRevision(20220909000000)

mod:RegisterCombat("combat")

mod:RegisterEventsInCombat(
	"SPELL_CAST_START 66118 67630 68646 68647 66134",
	"SPELL_CAST_SUCCESS 66012",
	"SPELL_AURA_APPLIED 67574 66013 67700 68509 68510 66012 10278",
	"SPELL_AURA_REFRESH 67574 66013 67700 68509 68510 66012",
	"SPELL_AURA_REMOVED 66013 67700 68509 68510 10278",
	"CHAT_MSG_RAID_BOSS_EMOTE",
	"UNIT_SPELLCAST_SUCCEEDED"
)

-- General
local enrageTimer			= mod:NewBerserkTimer(600) -- AC: boss_anubarak_trial.cpp:216

-- Stage One: Emerge
mod:AddTimerLine(DBM_CORE_L.SCENARIO_STAGE:format(1)..": "..GetSpellInfo(65982))
local warnEmerge			= mod:NewAnnounce("WarnEmerge", 3, "Interface\\AddOns\\DBM-Core\\textures\\CryptFiendUnBurrow.blp", nil, nil, nil, 65982)
local warnEmergeSoon		= mod:NewAnnounce("WarnEmergeSoon", 1, "Interface\\AddOns\\DBM-Core\\textures\\CryptFiendUnBurrow.blp", nil, nil, nil, 65982)
local warnAdds				= mod:NewAnnounce("warnAdds", 3, 45419, nil, nil, nil, 66332)
local preWarnShadowStrike	= mod:NewSoonAnnounce(66134, 3)
local warnShadowStrike		= mod:NewSpellAnnounce(66134, 4)
local warnFreezingSlash		= mod:NewTargetNoFilterAnnounce(66012, 2, nil, "Tank|Healer")

local specWarnShadowStrike	= mod:NewSpecialWarningSpell(66134, "Tank", nil, 2, 1) --Don't have a good voice for this. Need a "stun mob now"
local specWarnPCold			= mod:NewSpecialWarningYou(66013, false, nil, nil, 1, 2)

local timerEmerge			= mod:NewNextTimer(66.3, 65982, nil, nil, nil, 6, "Interface\\AddOns\\DBM-Core\\textures\\CryptFiendUnBurrow.blp", DBM_COMMON_L.IMPORTANT_ICON, nil, 1) -- AC: boss_anubarak_trial.cpp:325 + :341 (64.7 s + 1.6 s). Was 62. Time to Emerge, related to Phase 2, but it's here for better Grouping
local timerAdds				= mod:NewNextTimer(45, 66332, nil, nil, nil, 1, 45419, DBM_COMMON_L.TANK_ICON) -- AC: boss_anubarak_trial.cpp:309; 11 s after pull (:219), 5 s after emerge (:351)
local timerShadowStrike		= mod:NewNextTimer(30.5, 66134, nil, nil, nil, 3, nil, DBM_COMMON_L.DEADLY_ICON, nil, 3) -- AC: boss_anubarak_trial.cpp:314. Was Var "v30-45", when each Burrower timed its own Shadow Strike; now the boss makes all of them cast.
local timerFreezingSlash	= mod:NewCDTimer("v21-28", 66012, nil, "Tank|Healer", nil, 5, nil, DBM_COMMON_L.TANK_ICON) -- AC: boss_anubarak_trial.cpp:293. Was "v15-20".
local timerPCold			= mod:NewBuffActiveTimer(18, 66013, nil, nil, nil, 5, nil, DBM_COMMON_L.HEALER_ICON) -- Spell.dbc: 18 s. Was 15.
local timerPColdCD			= mod:NewCDTimer("v18-26", 66013, nil, "Healer", nil, 5, nil, DBM_COMMON_L.HEALER_ICON, true) -- AC: boss_anubarak_trial.cpp:303 (18-21 s while he is submerged, :301)

mod:AddSetIconOption("SetIconsOnPCold", 66013, true, 7, {1, 2, 3, 4, 5})
mod:AddBoolOption("AnnouncePColdIcons", false, nil, nil, nil, nil, 66013)
mod:AddBoolOption("AnnouncePColdIconsRemoved", false, nil, nil, nil, nil, 66013)

mod:GroupSpells(66332, 66134) -- Nerubian Burrower, Shadow Strike

-- Stage Two: Submerge Anub'Arak
mod:AddTimerLine(DBM_CORE_L.SCENARIO_STAGE:format(2)..": "..GetSpellInfo(65981))
local warnSubmerge			= mod:NewAnnounce("WarnSubmerge", 3, "Interface\\AddOns\\DBM-Core\\textures\\CryptFiendBurrow.blp", nil, nil, nil, 65981)
local warnSubmergeSoon		= mod:NewAnnounce("WarnSubmergeSoon", 2, "Interface\\AddOns\\DBM-Core\\textures\\CryptFiendBurrow.blp", nil, nil, nil, 65981)
local warnPursue			= mod:NewTargetNoFilterAnnounce(67574, 4)
local warnHoP				= mod:NewTargetNoFilterAnnounce(10278, 2, nil, false) --Heroic strat revolves around kiting pursue and using Hand of Protection.

local specWarnPursue		= mod:NewSpecialWarningRun(67574, nil, nil, 2, 4, 2)

local timerSubmerge			= mod:NewNextTimer(80, 65981, nil, nil, nil, 6, "Interface\\AddOns\\DBM-Core\\textures\\CryptFiendBurrow.blp", DBM_COMMON_L.IMPORTANT_ICON, nil, 1) -- Time to Submerge, related to Phase 1, but it's here for better Grouping
local timerHoP				= mod:NewBuffActiveTimer(10, 10278, nil, nil, nil, 5) --So we will track bops to make this easier.

mod:AddSetIconOption("PursueIcon", 67574, true, 0, {8})

-- Stage Three: Leeching Swarm
mod:AddTimerLine(DBM_CORE_L.SCENARIO_STAGE:format(3)..": "..GetSpellInfo(66118))
local warnPhase3			= mod:NewPhaseAnnounce(3, nil, 66118)

mod:AddBoolOption("RemoveHealthBuffsInP3", false, nil, nil, nil, nil, 66118)

mod.vb.Burrowed = false

--"<40.90 19:45:27> [UNIT_SPELLCAST_SUCCEEDED] Anub'arak -Nerubian Burrower- [[boss1:Nerubian Burrower::0:]]", -- [1059]
--[[disabling adds scheduling since we have proper event for this
local function Adds(self)
	if self:IsInCombat() then
		if not self.vb.Burrowed then
			timerAdds:Start()
			warnAdds:Schedule(45)
			self:Schedule(45, Adds, self)
		end
	end
end]]

-- AC: boss_anubarak_trial.cpp:312. Heroic: the boss makes every Burrower cast Shadow Strike, 30 s after the pull
-- (:222), 35 s after he emerged (:355) and every 30.5 s after that. Upstream timed it per Burrower.
local function ShadowStrike(self, time)
	timerShadowStrike:Restart(time)
	preWarnShadowStrike:Cancel()
	preWarnShadowStrike:Schedule((time or 30.5) - 5.5)
end

function mod:AnnouncePcoldIcons(uId, icon)
	if self.Options.AnnouncePColdIcons and DBM:IsInGroup() and DBM:GetRaidRank() > 1 then
		SendChatMessage(L.PcoldIconSet:format(icon, DBM:GetUnitFullName(uId)), DBM:IsInRaid() and "RAID" or "PARTY")
	end
end

function mod:RemoveBuffs() -- Remove HP buffs for p3
	CancelUnitBuff("player", (GetSpellInfo(47440)))		-- Commanding Shout
	CancelUnitBuff("player", (GetSpellInfo(48161)))		-- Power Word: Fortitude
	CancelUnitBuff("player", (GetSpellInfo(48162)))		-- Prayer of Fortitude
	CancelUnitBuff("player", (GetSpellInfo(72590)))		-- Runescroll of Fortitude
end

function mod:OnCombatStart(delay)
	self:SetStage(1)
	self.vb.Burrowed = false
	timerAdds:Start(11-delay) -- AC: boss_anubarak_trial.cpp:219. Was "v5-8".
--	warnAdds:Schedule(10-delay)
--	self:Schedule(10-delay, Adds, self)
	warnSubmergeSoon:Schedule(70-delay)
	timerSubmerge:Start(-delay)
	enrageTimer:Start(-delay)
	timerFreezingSlash:Start("v21-28") -- AC: boss_anubarak_trial.cpp:217. Was "v7-15".
	timerPColdCD:Start("v17-30") -- AC: boss_anubarak_trial.cpp:218
	if self:IsHeroic() then
		ShadowStrike(self, 30-delay) -- AC: boss_anubarak_trial.cpp:222
	end
end

function mod:SPELL_CAST_START(args)
	if args:IsSpellID(66118, 67630, 68646, 68647) then			-- Swarm (start p3)
		self:SetStage(3)
		warnPhase3:Show()
		warnEmergeSoon:Cancel()
		warnSubmergeSoon:Cancel()
		timerEmerge:Stop()
		timerSubmerge:Stop()
		if self:IsNormal() then
			timerAdds:Cancel()
--			warnAdds:Cancel()
--			self:Unschedule(Adds)
		end
		if self.Options.RemoveHealthBuffsInP3 then
			mod:ScheduleMethod(0.1, "RemoveBuffs")
		end
	elseif args.spellId == 66134 and self:IsHeroic() and self:AntiSpam(2, 1) then	-- Shadow Strike
		ShadowStrike(self)
		if self.Options.SpecWarn66134spell then
			specWarnShadowStrike:Show()
		else
			warnShadowStrike:Show()
		end
	end
end

function mod:SPELL_CAST_SUCCESS(args)
	if args.spellId == 66012 then							-- Freezing Slash (caught one log where AURA_APPLIED was not present in one of the casts, so start timer on cast success instead)
		timerFreezingSlash:Start()
	end
end

function mod:SPELL_AURA_APPLIED(args)
	local spellId = args.spellId
	if spellId == 67574 then			-- Pursue
		if args:IsPlayer() then
			specWarnPursue:Show()
			specWarnPursue:Play("justrun")
			specWarnPursue:ScheduleVoice(1.5, "keepmove")
		else
			warnPursue:Show(args.destName)
		end
		if self.Options.PursueIcon then
			self:SetIcon(args.destName, 8, 15)
		end
	elseif args:IsSpellID(66013, 67700, 68509, 68510) then		-- Penetrating Cold
		timerPCold:Show()
		if self:AntiSpam(5, 2) then
			timerPColdCD:Start(self.vb.Burrowed and "v18-21" or nil) -- AC: boss_anubarak_trial.cpp:301
		end
		if args:IsPlayer() then
			specWarnPCold:Show()
			specWarnPCold:Play("targetyou")
		end
		if self.Options.SetIconsOnPCold then
			local maxIcon = self:IsDifficulty("normal25", "heroic25") and 5 or 2
			self:SetSortedIcon("roster", 1, args.destName, 1, maxIcon, false, "AnnouncePcoldIcons")
		end
	elseif spellId == 66012 then							-- Freezing Slash
		warnFreezingSlash:Show(args.destName)
	elseif spellId == 10278 and self:IsInCombat() then		-- Hand of Protection
		warnHoP:Show(args.destName)
		timerHoP:Start(args.destName)
	end
end
mod.SPELL_AURA_REFRESH = mod.SPELL_AURA_APPLIED

function mod:SPELL_AURA_REMOVED(args)
	if args:IsSpellID(66013, 67700, 68509, 68510) then			-- Penetrating Cold
		if self.Options.SetIconsOnPCold then
			self:SetIcon(args.destName, 0)
			if self.Options.AnnouncePColdIconsRemoved and DBM:GetRaidRank() > 1 then
				SendChatMessage(L.PcoldIconRemoved:format(args.destName), "RAID")
			end
		end
	elseif args.spellId == 10278 and self:IsInCombat() then		-- Hand of Protection
		timerHoP:Cancel(args.destName)
	end
end

function mod:CHAT_MSG_RAID_BOSS_EMOTE(msg)
	if msg and msg:find(L.Burrow) then
		self:SetStage(2)
		self.vb.Burrowed = true
		timerAdds:Cancel()
		warnAdds:Cancel()
		warnSubmerge:Show()
		warnEmergeSoon:Schedule(56.3) -- 10 s before he emerges. Was 52.
		timerEmerge:Start()
		timerFreezingSlash:Stop()
		if self:IsHeroic() then
			timerShadowStrike:Cancel()
			preWarnShadowStrike:Cancel()
		end
	elseif msg and msg:find(L.Emerge) then
		self:SetStage(1)
		self.vb.Burrowed = false
		timerEmerge:Cancel()
		timerAdds:Start(5) -- AC: boss_anubarak_trial.cpp:351. Was "v5-8".
		warnEmerge:Show()
		warnSubmergeSoon:Schedule(64.5) -- 10 s before he submerges. Was 70.
		timerSubmerge:Start(74.5) -- AC: boss_anubarak_trial.cpp:353. Was the 80 s of the pull.
		timerFreezingSlash:Start("v6-18") -- AC: boss_anubarak_trial.cpp:352. Was "v7-15".
		if self:IsHeroic() then
			ShadowStrike(self, 35) -- AC: boss_anubarak_trial.cpp:355
		end
	end
end

function mod:UNIT_SPELLCAST_SUCCEEDED(_, spellName)
	if spellName == GetSpellInfo(66332) then -- Nerubian Borrower
		self:SendSync("Adds")
	end
end

function mod:OnSync(msg)
	if msg == "Adds" and self:IsInCombat() then
		warnAdds:Show()
		timerAdds:Start()
	end
end
