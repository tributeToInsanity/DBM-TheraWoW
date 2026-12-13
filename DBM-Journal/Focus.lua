local _, ns = ...

local DBM = DBM

-- Focus mode: only the warnings and timers of abilities that the journal flags
-- as important for the player's role stay on.
--
-- DBM checks mod.Options[<option>] before it shows an announce, a special
-- warning or a timer, so Focus mode works through those switches and needs no
-- change in DBM-Core. For every boss module that has journal data it switches
-- off the options of objects whose spell belongs to a journal ability that is
-- not (important and for my role). Objects without a matching ability are left
-- alone, and so are berserk, pull and phase timers.
--
-- mod.Options is the table DBM writes to its SavedVariables. Every switch that
-- Focus mode turns off is therefore recorded in DBMJ_DB.focus.saved and turned
-- back on when Focus mode is disabled and at logout, so the user's own DBM
-- settings are what ends up on disk. If the client dies without a logout the
-- record survives in DBMJ_DB and is replayed at the next login.

local Focus = {}
ns.Focus = Focus

-- Timer and announce types that are never hidden.
local KEEP_TYPES = {
	berserk = true, combat = true, roleplay = true, achievement = true,
	stage = true, stagecount = true, stagecountcycle = true, stagecontext = true, stagecontextcount = true,
	intermission = true, intermissioncount = true,
	phase = true, prephase = true, phasechange = true,
}

-- ids[spellId] and names[spellName] -> list of abilities
local function abilityIndex(boss)
	local ids, names = {}, {}
	local function add(map, key, ability)
		if key then
			map[key] = map[key] or {}
			tinsert(map[key], ability)
		end
	end
	for _, phase in ipairs(boss.phases) do
		for _, ability in ipairs(phase.abilities) do
			if ability.spellId then
				add(ids, ability.spellId, ability)
				for _, id in ipairs(ability.spellIds or {}) do
					if id ~= ability.spellId then
						add(ids, id, ability)
					end
				end
				add(names, (GetSpellInfo(ability.spellId)), ability)
			end
		end
	end
	return ids, names
end

local function wanted(abilities, role)
	for _, ability in ipairs(abilities) do
		if ability.important and ns:IsAbilityForRole(ability, role) then
			return true
		end
	end
	return false
end

-- Turns everything back on that Focus mode switched off in this module.
function Focus:RestoreMod(mod)
	local saved = ns.db.focus.saved[mod.id]
	if not saved then
		return
	end
	for option in pairs(saved) do
		if mod.Options[option] == false then
			mod.Options[option] = true
		end
	end
	ns.db.focus.saved[mod.id] = nil
end

-- Switches off what the role does not need. Returns the number of switches.
function Focus:FilterMod(mod, boss)
	local role = ns:GetRole()
	local ids, names = abilityIndex(boss)
	local saved, count = {}, 0
	for _, list in ipairs({ mod.timers, mod.announces, mod.specwarns }) do
		for _, object in ipairs(list) do
			local option, spellId = object.option, object.spellId
			if option and type(spellId) == "number" and mod.Options[option] == true and not KEEP_TYPES[object.type or ""] then
				local abilities = ids[spellId] or names[GetSpellInfo(spellId) or false]
				if abilities and not wanted(abilities, role) then
					mod.Options[option] = false
					saved[option] = true
					count = count + 1
				end
			end
		end
	end
	if count > 0 then
		ns.db.focus.saved[mod.id] = saved
	end
	return count
end

-- Brings every loaded boss module in line with the current setting and role.
-- Safe to call at any time and as often as needed.
function Focus:Apply()
	if not ns.db then
		return
	end
	local enabled = ns.db.focus.enabled
	self.hidden = 0
	for key, entry in pairs(ns.byKey) do
		local mod = DBM:GetModByName(key)
		if mod and mod.Options then
			self:RestoreMod(mod)
			if enabled then
				self.hidden = self.hidden + self:FilterMod(mod, entry.boss)
			end
		end
	end
	self.appliedRole = ns:GetRole()
end

-- Re-applies only when the role really changed (the events behind this fire often).
function Focus:OnRoleChanged()
	if ns.db and ns.db.focus.enabled and self.appliedRole ~= ns:GetRole() then
		self:Apply()
	end
end

function Focus:IsEnabled()
	return ns.db.focus.enabled
end

function Focus:SetEnabled(enabled)
	ns.db.focus.enabled = enabled and true or false
	self:Apply()
end

-- Number of warnings and timers currently switched off by Focus mode.
function Focus:GetHiddenCount()
	return self.hidden or 0
end

-- Boss modules load on demand and DBM attaches their saved options right after
-- the addon file ran, so wait a moment before touching them.
function Focus:OnAddonLoaded(name)
	if type(name) == "string" and name:sub(1, 4) == "DBM-" and name ~= "DBM-Journal" then
		DBM:Unschedule(Focus.Apply, Focus)
		DBM:Schedule(1, Focus.Apply, Focus)
	end
end

-- Leaves the user's own settings in DBM's saved variables.
function Focus:OnLogout()
	for key in pairs(ns.byKey) do
		local mod = DBM:GetModByName(key)
		if mod and mod.Options then
			self:RestoreMod(mod)
		end
	end
end
