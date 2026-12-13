-- Test fixture: a small module in the style of a DBM boss mod.
-- Values are chosen to exercise the timer diff, they are not the shipped ones.
local mod	= DBM:NewMod("Festergut", "DBM-Icecrown", 2)
local L		= mod:GetLocalizedStrings()

mod:SetRevision("20260101000000")
mod:SetCreatureID(36626)
mod:SetEncounterID(849)
mod:RegisterCombat("combat")

mod:RegisterEventsInCombat(
	"SPELL_CAST_START 69195 71219 73031 73032",
	"SPELL_CAST_SUCCESS 69278 71221 72219",
	"SPELL_AURA_APPLIED 69166 69240"
)

local myRealm = select(3, DBM:GetMyPlayerInfo())

local warnGasSpore			= mod:NewTargetNoFilterAnnounce(69279, 4)
local warnVileGas			= mod:NewTargetAnnounce(69240, 3)
local specWarnPungentBlight	= mod:NewSpecialWarningSpell(69195, nil, nil, nil, 2, 2)

local timerGasSporeCD		= mod:NewVarTimer("v40-45", 69279, nil, nil, nil, 3)
local timerInhaledBlight	= mod:NewVarTimer("v33.5-35", 69166, nil, nil, nil, 6)
local timerGastricBloatCD	= mod:NewCDTimer(20, 72219, nil, "Tank|Healer", nil, 5) -- wrong on purpose
local timerVileGas			= mod:NewBuffFadesTimer(6, 69240, nil, false, nil, 3)
local timerPungentCast		= mod:NewCastTimer(69195)
local timerUnrelatedCD		= mod:NewCDTimer(12, 70852, nil, nil, nil, 3)
--local timerOld			= mod:NewCDTimer(99, 69195)
local berserkTimer			= mod:NewBerserkTimer((myRealm == "Lordaeron") and 270 or 300)

function mod:OnCombatStart(delay)
	berserkTimer:Start(-delay)
	timerInhaledBlight:Start(sformat("v%s-%s", 28.5-delay, 33.5-delay))
	timerGasSporeCD:Start(20-delay) -- single value where the script has a range
	timerGastricBloatCD:Start(12.5-delay)
end

function mod:SPELL_CAST_START(args)
	if args:IsSpellID(69195, 71219, 73031, 73032) then
		specWarnPungentBlight:Show()
		timerPungentCast:Start()
	end
end

function mod:SPELL_CAST_SUCCESS(args)
	local spellId = args.spellId
	if args:IsSpellID(69278, 71221) then
		timerGasSporeCD:Start()
	elseif spellId == 72219 then
		timerGastricBloatCD:Start()
	end
end

function mod:SPELL_AURA_APPLIED(args)
	if args.spellId == 69166 then
		timerInhaledBlight:Start()
	elseif args.spellId == 69240 then
		warnVileGas:Show(args.destName)
		timerVileGas:Start()
	end
end
