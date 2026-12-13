local addonName, ns = ...
local L = ns.L

-- Public handle for macros, other addons and the test harness.
DBMJ = ns

ns.version = GetAddOnMetadata(addonName, "Version") or "?"
ns.ROLES = { "tank", "healer", "melee", "ranged" }
ns.DIFFICULTIES = { "10N", "25N", "10H", "25H" }

local DBM = DBM

---------------------------------------------------------------------------
--  Saved variables
---------------------------------------------------------------------------

local defaults = {
	version = 1,
	role = "auto", -- auto | tank | healer | melee | ranged
	observe = true,
	main = {
		scale = 1,
		tab = "overview",
		roleFilter = "mine", -- mine | all | tank | healer | melee | ranged
		heroic = false,
		size = 10,
	},
	compact = {
		enabled = true,
		onTarget = true,
		onPull = true,
		combat = "shrink", -- show | shrink | hide
		scale = 1,
		max = 5,
	},
	observed = {}, -- [bossKey][difficulty][spellId] = { first = {..}, gaps = {..} }
	focus = {
		enabled = false,
		saved = {}, -- [modName][optionName] = true: DBM switches turned off by Focus mode
	},
	arrows = true,
	elvui = true, -- ElvUI look for the windows when ElvUI is loaded (UI/Skin.lua)
}

local function applyDefaults(target, source)
	for key, value in pairs(source) do
		if type(value) == "table" then
			if type(target[key]) ~= "table" then
				target[key] = {}
			end
			applyDefaults(target[key], value)
		elseif target[key] == nil then
			target[key] = value
		end
	end
end

function ns:InitDB()
	if type(DBMJ_DB) ~= "table" then
		DBMJ_DB = {}
	end
	applyDefaults(DBMJ_DB, defaults)
	self.db = DBMJ_DB
end

function ns:Print(text)
	DEFAULT_CHAT_FRAME:AddMessage("|cffff7d0aDBM|r |cff69ccf0Journal|r: " .. tostring(text))
end

---------------------------------------------------------------------------
--  Data index
---------------------------------------------------------------------------

ns.raids = {} -- sorted list of { key, data }
ns.byNpc = {} -- npcId -> { raid = key, boss = bossTable }
ns.byKey = {} -- DBM mod name -> { raid = key, boss = bossTable }

function ns:BuildIndex()
	wipe(self.raids)
	wipe(self.byNpc)
	wipe(self.byKey)
	for key, raid in pairs(DBMJ_Data or {}) do
		tinsert(self.raids, { key = key, data = raid })
		for _, boss in ipairs(raid.bosses) do
			local entry = { raid = key, boss = boss }
			self.byKey[boss.key] = entry
			self.byNpc[boss.npcId] = entry
			for _, id in ipairs(boss.npcIds or {}) do
				self.byNpc[id] = entry
			end
		end
	end
	table.sort(self.raids, function(a, b)
		local ao, bo = a.data.order or 0, b.data.order or 0
		if ao ~= bo then
			return ao > bo -- newest raid first
		end
		return a.data.name < b.data.name
	end)
end

function ns:GetRaid(key)
	return DBMJ_Data and DBMJ_Data[key]
end

-- The raid whose zone the player is standing in, if any.
function ns:GetCurrentRaidKey()
	local zone = GetRealZoneText()
	for _, raid in ipairs(self.raids) do
		if raid.data.zone == zone or raid.data.name == zone then
			return raid.key
		end
	end
end

-- Journal entry of a unit: nil for players and for creatures that are not bosses.
function ns:GetUnitBoss(unit)
	if not UnitExists(unit) or UnitIsPlayer(unit) then
		return
	end
	local guid = UnitGUID(unit)
	if not guid then
		return
	end
	return self.byNpc[DBM:GetCIDFromGUID(guid)]
end

---------------------------------------------------------------------------
--  Role
---------------------------------------------------------------------------

-- Role per talent tree. Hybrid trees that can tank are resolved below.
local TREE_ROLES = {
	WARRIOR = { "melee", "melee", "tank" },
	PALADIN = { "healer", "tank", "melee" },
	HUNTER = { "ranged", "ranged", "ranged" },
	ROGUE = { "melee", "melee", "melee" },
	PRIEST = { "healer", "healer", "ranged" },
	DEATHKNIGHT = { "melee", "melee", "melee" },
	SHAMAN = { "ranged", "melee", "healer" },
	MAGE = { "ranged", "ranged", "ranged" },
	WARLOCK = { "ranged", "ranged", "ranged" },
	DRUID = { "ranged", "melee", "healer" },
}

-- Frost Presence, Bear Form, Dire Bear Form
local TANK_STANCES = { 48263, 5487, 9634 }

local function hasTankStance()
	for _, spellId in ipairs(TANK_STANCES) do
		if DBM:UnitBuff("player", spellId) then
			return true
		end
	end
	return false
end

-- Death knights can tank in every tree and feral druids share one tree for
-- bear and cat. LibGroupTalents (shipped with DBM-Core) scores the tanking
-- talents; the active presence or form is the fallback while it has no data.
local function isHybridTank()
	local lgt = LibStub and LibStub("LibGroupTalents-1.0", true)
	local role = lgt and lgt:GetUnitRole("player")
	if role then
		return role == "tank"
	end
	return hasTankStance()
end

function ns:DetectRole()
	local _, class = UnitClass("player")
	local trees = TREE_ROLES[class]
	if not trees then
		return "melee"
	end
	local best, bestPoints = 1, -1
	local group = GetActiveTalentGroup and GetActiveTalentGroup() or 1
	for tab = 1, GetNumTalentTabs() do
		local _, _, points = GetTalentTabInfo(tab, false, false, group)
		if (points or 0) > bestPoints then
			best, bestPoints = tab, points or 0
		end
	end
	local role = trees[best] or "melee"
	if class == "DEATHKNIGHT" or (class == "DRUID" and best == 2) then
		if isHybridTank() then
			role = "tank"
		end
	end
	return role
end

-- The role used for filtering: the manual choice, or the detected one.
function ns:GetRole()
	local choice = self.db.role
	if choice ~= "auto" then
		return choice, false
	end
	if not self.detectedRole then
		self.detectedRole = self:DetectRole()
	end
	return self.detectedRole, true
end

function ns:SetRole(role)
	self.db.role = role
	self.detectedRole = nil
	self.Focus:OnRoleChanged()
	self:Refresh()
end

---------------------------------------------------------------------------
--  Difficulty
---------------------------------------------------------------------------

-- size (10 or 25), heroic (boolean), key ("10N" ...), fromInstance (boolean).
-- Inside a raid instance the real difficulty wins over the saved choice.
function ns:GetDifficulty()
	local size, heroic, fromInstance = self.db.main.size, self.db.main.heroic, false
	local _, instanceType = GetInstanceInfo()
	if instanceType == "raid" then
		local difficulty = DBM:GetCurrentInstanceDifficulty()
		local mode, players = (difficulty or ""):match("^(%a+)(%d+)$")
		if (mode == "normal" or mode == "heroic") and (players == "10" or players == "25") then
			size, heroic, fromInstance = tonumber(players), mode == "heroic", true
		end
	end
	return size, heroic, size .. (heroic and "H" or "N"), fromInstance
end

local DIFFICULTY_INDEX = { ["10N"] = 1, ["25N"] = 2, ["10H"] = 3, ["25H"] = 4 }

-- Spell id of an ability for a difficulty; the base id if it has no variants.
function ns:GetAbilitySpell(ability, difficulty)
	if ability.spellIds then
		return ability.spellIds[DIFFICULTY_INDEX[difficulty]] or ability.spellId
	end
	return ability.spellId
end

function ns:GetAbilityName(ability)
	if ability.name then
		return ability.name
	end
	return ability.spellId and GetSpellInfo(ability.spellId) or "?"
end

local QUESTION_MARK = "Interface\\Icons\\INV_Misc_QuestionMark"

function ns:GetAbilityIcon(ability, difficulty)
	local spellId = self:GetAbilitySpell(ability, difficulty)
	if spellId then
		local _, _, icon = GetSpellInfo(spellId)
		if not icon and spellId ~= ability.spellId then
			_, _, icon = GetSpellInfo(ability.spellId)
		end
		return icon or QUESTION_MARK
	end
	return ability.icon or QUESTION_MARK
end

-- Whether an ability exists on this difficulty.
function ns:IsAbilityActive(ability, size, heroic)
	if ability.heroicOnly and not heroic then
		return false
	end
	if ability.size and ability.size ~= size then
		return false
	end
	return true
end

-- Whether an ability concerns a role. No roles listed means everyone.
function ns:IsAbilityForRole(ability, role)
	if role == "all" or #ability.roles == 0 then
		return true
	end
	for _, r in ipairs(ability.roles) do
		if r == role then
			return true
		end
	end
	return false
end

-- The abilities flagged as important for a role, in fight order.
function ns:GetImportantAbilities(boss, role, size, heroic, max)
	local list = {}
	for _, phase in ipairs(boss.phases) do
		for _, ability in ipairs(phase.abilities) do
			if ability.important and self:IsAbilityActive(ability, size, heroic) and self:IsAbilityForRole(ability, role) then
				tinsert(list, ability)
				if max and #list >= max then
					return list
				end
			end
		end
	end
	return list
end

---------------------------------------------------------------------------
--  Timer formatting
---------------------------------------------------------------------------

local function formatNumber(n)
	if n == math.floor(n) then
		return ("%d"):format(n)
	end
	return (("%.2f"):format(n):gsub("0+$", ""))
end

-- "15", "10-15"; picks the value of the difficulty when the script has one.
function ns:FormatRange(value, difficulty)
	if not value then
		return nil
	end
	local range = value
	if value.byDifficulty and value.byDifficulty[difficulty] then
		range = value.byDifficulty[difficulty]
	end
	if range.min == range.max then
		return formatNumber(range.min)
	end
	return formatNumber(range.min) .. "-" .. formatNumber(range.max)
end

-- "first 10-15 s, then every 15-20 s"
function ns:FormatTimer(timer, difficulty)
	if not timer then
		return nil
	end
	local parts = {}
	local first = self:FormatRange(timer.first, difficulty)
	if first then
		local text = L.TIMER_FIRST .. " " .. L.SECONDS:format(first)
		if timer.firstNote then
			text = text .. " " .. timer.firstNote
		end
		tinsert(parts, text)
	end
	local cd = self:FormatRange(timer.cd, difficulty)
	if cd then
		tinsert(parts, L.TIMER_REPEAT .. " " .. L.SECONDS:format(cd))
	end
	return table.concat(parts, ", ")
end

---------------------------------------------------------------------------
--  Refresh fan-out
---------------------------------------------------------------------------

function ns:Refresh()
	if self.Main and self.Main.frame and self.Main.frame:IsShown() then
		self.Main:Update()
	end
	if self.Compact and self.Compact.frame and self.Compact.frame:IsShown() then
		self.Compact:Update()
	end
end

---------------------------------------------------------------------------
--  Events
---------------------------------------------------------------------------

local events = CreateFrame("Frame")
ns.events = events

local handlers = {}

events:SetScript("OnEvent", function(_, event, ...)
	local handler = handlers[event]
	if handler then
		handler(...)
	end
end)

function handlers.ADDON_LOADED(name)
	if name ~= addonName then
		ns.Focus:OnAddonLoaded(name) -- boss modules load on demand
		return
	end
	ns:InitDB()
	ns:BuildIndex()
end

local function roleMayHaveChanged()
	ns.detectedRole = nil
	if ns.db and ns.db.role == "auto" then
		ns.Focus:OnRoleChanged()
		ns:Refresh()
	end
end

function handlers.PLAYER_LOGIN()
	if ns.Options then
		ns.Options:Register()
	end

	-- The talent library reads talents after the client reports them, so its
	-- answer for bear or cat, tank or damage death knight can arrive later.
	local lgt = LibStub and LibStub("LibGroupTalents-1.0", true)
	if lgt and lgt.RegisterCallback then
		lgt.RegisterCallback(ns, "LibGroupTalents_Update", roleMayHaveChanged)
	end

	ns.Focus:Apply()
	ns.Minimap:Hook()

	DBM:RegisterCallback("DBM_Pull", function(_, mod)
		local entry = mod and ns.byKey[mod.id]
		if not entry then
			return
		end
		if ns.Observed then
			ns.Observed:Start(entry.boss)
		end
		if ns.Focus:IsEnabled() then
			ns.Focus:Apply() -- DBM may have swapped the option tables (profiles) since the last time
		end
		ns.Arrows:Start(entry.boss)
		ns.Compact:OnEncounter(entry, "pull")
	end)
	local function ended(_, mod)
		local entry = mod and ns.byKey[mod.id]
		if not entry then
			return
		end
		if ns.Observed then
			ns.Observed:Stop()
		end
		ns.Arrows:Stop()
		ns.Compact:OnEncounterEnd(entry)
	end
	DBM:RegisterCallback("DBM_Kill", ended)
	DBM:RegisterCallback("DBM_Wipe", ended)
end

function handlers.PLAYER_LOGOUT()
	ns.Focus:OnLogout()
end

handlers.PLAYER_TALENT_UPDATE = roleMayHaveChanged
handlers.ACTIVE_TALENT_GROUP_CHANGED = roleMayHaveChanged
handlers.UPDATE_SHAPESHIFT_FORM = roleMayHaveChanged

function handlers.PLAYER_TARGET_CHANGED()
	local entry = ns:GetUnitBoss("target")
	if entry and not UnitIsDead("target") then
		ns.Compact:OnEncounter(entry, "target")
	else
		ns.Compact:OnTargetLost()
	end
end

-- Only some AzerothCore scripts send the boss frames (Gunship, Blood Princes,
-- Valithria in Icecrown Citadel), so this is an extra trigger, not the main one.
function handlers.INSTANCE_ENCOUNTER_ENGAGE_UNIT()
	for i = 1, 4 do
		local entry = ns:GetUnitBoss("boss" .. i)
		if entry then
			ns.Compact:OnEncounter(entry, "pull")
			return
		end
	end
end

function handlers.PLAYER_REGEN_DISABLED()
	ns.Compact:OnCombat(true)
end

function handlers.PLAYER_REGEN_ENABLED()
	ns.Compact:OnCombat(false)
end

-- The difficulty shown follows the instance, so redraw when it may have changed.
function handlers.ZONE_CHANGED_NEW_AREA()
	ns:Refresh()
end
handlers.UPDATE_INSTANCE_INFO = handlers.ZONE_CHANGED_NEW_AREA

for event in pairs(handlers) do
	events:RegisterEvent(event)
end

---------------------------------------------------------------------------
--  Slash command
---------------------------------------------------------------------------

SLASH_DBMJOURNAL1 = "/dbmj"
SLASH_DBMJOURNAL2 = "/dbmjournal"

SlashCmdList["DBMJOURNAL"] = function(input)
	local command, rest = (input or ""):lower():match("^%s*(%S*)%s*(.-)%s*$")
	if command == "" then
		ns.Main:Toggle()
	elseif command == "compact" then
		local entry = ns:GetUnitBoss("target") or ns.Main:GetSelection()
		if entry then
			ns.Compact:Show(entry, true)
		else
			ns:Print(L.SLASH_NO_BOSS)
		end
	elseif command == "role" then
		local valid = rest == "auto"
		for _, role in ipairs(ns.ROLES) do
			valid = valid or role == rest
		end
		if valid then
			ns:SetRole(rest)
			ns:Print(L.SLASH_ROLE_SET:format(L["ROLE_" .. ns:GetRole()]))
		else
			ns:Print(L.SLASH_ROLE_BAD)
		end
	elseif command == "scale" then
		local scale = tonumber(rest)
		if scale then
			ns.Main:SetScale(scale)
		end
	elseif command == "reset" then
		ns.Main:ResetPosition()
		ns.Compact:ResetPosition()
		ns:Print(L.SLASH_RESET)
	elseif command == "focus" or command == "arrows" then
		local value
		if rest == "on" or rest == "off" then
			value = rest == "on"
		elseif command == "focus" then
			value = not ns.Focus:IsEnabled()
		else
			value = not ns.db.arrows
		end
		if command == "focus" then
			ns.Focus:SetEnabled(value)
			ns:Print(value and L.FOCUS_ON:format(L["ROLE_" .. ns:GetRole()], ns.Focus:GetHiddenCount()) or L.FOCUS_OFF)
		else
			ns.db.arrows = value
			ns:Print(value and L.ARROWS_ON or L.ARROWS_OFF)
		end
	elseif command == "skin" then
		if not ns.Skin:IsAvailable() then
			ns:Print(L.SKIN_NO_ELVUI)
		else
			if rest == "on" or rest == "off" then
				ns.Skin:SetEnabled(rest == "on")
			else
				ns.Skin:SetEnabled(not ns.db.elvui)
			end
			ns:Print(ns.db.elvui and L.SKIN_ON or L.SKIN_OFF)
		end
	elseif command == "options" or command == "config" then
		ns.Options:Open()
	else
		for _, line in ipairs(L.SLASH_HELP) do
			ns:Print(line)
		end
	end
end
