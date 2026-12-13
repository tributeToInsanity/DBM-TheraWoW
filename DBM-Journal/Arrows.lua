local _, ns = ...

local DBM = DBM

-- Arrows for abilities whose journal data defines one:
--   arrow = { mode = "to" | "away", aura = <spellId>, show = "marked", distance = <yards>, time = <seconds> }
-- While a raid member carries the debuff, DBM's arrow points to or away from
-- that player. Only DBM.Arrow is used; an arrow shown by a boss module is never
-- replaced.

local Arrows = {}
ns.Arrows = Arrows

local frame = CreateFrame("Frame")
local byAura = {} -- localized aura name -> { ability = ..., marked = { [playerName] = true } }
local active = false
local shownFor -- the byAura entry our arrow is currently shown for
local shownUntil = 0 -- GetTime() at which DBM hides that arrow by itself

local PLAYER_FLAG = COMBATLOG_OBJECT_TYPE_PLAYER or 0x00000400

-- Squared map distance between the player and a raid member; nil if unknown.
-- Only used to pick the nearest of several marked players.
local function mapDistance(name)
	local px, py = GetPlayerMapPosition("player")
	local x, y = GetPlayerMapPosition(name)
	if (px == 0 and py == 0) or (x == 0 and y == 0) then
		return nil
	end
	local dx, dy = (x - px) * 1.5, y - py -- maps are 3:2
	return dx * dx + dy * dy
end

local function nearestMarked(marked, me)
	local best, bestDistance
	for name in pairs(marked) do
		if name ~= me then
			local distance = mapDistance(name)
			if not best or (distance and (not bestDistance or distance < bestDistance)) then
				best, bestDistance = name, distance or bestDistance
			end
		end
	end
	return best
end

local function hide(entry)
	if shownFor and (not entry or shownFor == entry) then
		shownFor = nil
		if GetTime() < shownUntil then -- afterwards a visible arrow is somebody else's
			DBM.Arrow:Hide()
		end
	end
end

local function update(entry)
	local arrow = entry.ability.arrow
	local me = UnitName("player")
	local marked = entry.marked[me]
	if (arrow.show == "marked") ~= (marked and true or false) then
		return hide(entry) -- "marked": only marked players; otherwise only the others
	end
	local target = nearestMarked(entry.marked, me)
	if not target then
		return hide(entry)
	end
	local ours = shownFor ~= nil and GetTime() < shownUntil
	if DBM.Arrow:IsShown() and not (ours and shownFor == entry) then
		return -- a boss module's arrow, or ours for another ability, is up
	end
	-- With a player name the second argument is unused: (name, _, hideDistance, hideTime).
	local time = arrow.time or 10
	if arrow.mode == "to" then
		DBM.Arrow:ShowRunTo(target, nil, arrow.distance or 3, time)
	else
		DBM.Arrow:ShowRunAway(target, nil, arrow.distance or 10, time)
	end
	shownFor, shownUntil = entry, GetTime() + time
end

local function isGroupMember(name, flags)
	if not name or bit.band(flags or 0, PLAYER_FLAG) == 0 then
		return false
	end
	return name == UnitName("player") or UnitInRaid(name) or UnitInParty(name)
end

frame:SetScript("OnEvent", function(_, _, _, event, _, _, _, _, destName, destFlags, _, spellName)
	if event ~= "SPELL_AURA_APPLIED" and event ~= "SPELL_AURA_REMOVED" then
		return
	end
	local entry = byAura[spellName]
	if not entry or not isGroupMember(destName, destFlags) then
		return
	end
	entry.marked[destName] = event == "SPELL_AURA_APPLIED" or nil
	update(entry)
end)

-- Starts watching for the boss's arrow debuffs. Called when DBM reports the pull.
function Arrows:Start(boss)
	self:Stop()
	if not ns.db.arrows then
		return
	end
	local size, heroic = ns:GetDifficulty()
	local role = ns:GetRole()
	for _, phase in ipairs(boss.phases) do
		for _, ability in ipairs(phase.abilities) do
			local arrow = ability.arrow
			local name = arrow and arrow.aura and GetSpellInfo(arrow.aura)
			if name and not byAura[name] and ns:IsAbilityActive(ability, size, heroic) and ns:IsAbilityForRole(ability, role) then
				byAura[name] = { ability = ability, marked = {} }
				active = true
			end
		end
	end
	if active then
		frame:RegisterEvent("COMBAT_LOG_EVENT_UNFILTERED")
	end
end

function Arrows:Stop()
	if active then
		frame:UnregisterEvent("COMBAT_LOG_EVENT_UNFILTERED")
		active = false
	end
	hide()
	wipe(byAura)
end

function Arrows:IsActive()
	return active
end
