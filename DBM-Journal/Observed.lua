local _, ns = ...

-- Measures when boss abilities are actually cast in the player's own fights:
-- time of the first cast after the pull and the gaps between casts. The
-- Timers tab shows these next to the AzerothCore values.
--
-- This is a rough in-game cross-check. The calibration command of
-- tools/ac-extract (Transcriptor logs) is the precise one.

local Observed = {}
ns.Observed = Observed

local MAX_FIRST = 10 -- pulls remembered per spell
local MAX_GAPS = 40 -- intervals remembered per spell
local COMBATLOG_PLAYER = 0x00000400 -- COMBATLOG_OBJECT_TYPE_PLAYER

local watched = {
	SPELL_CAST_START = true,
	SPELL_CAST_SUCCESS = true,
	SPELL_SUMMON = true,
	SPELL_AURA_APPLIED = true,
}

local frame = CreateFrame("Frame")
local active -- state of the running encounter, nil outside of one

local function record(list, value, max)
	tinsert(list, value)
	while #list > max do
		tremove(list, 1)
	end
end

-- 3.3.5a passes the combat log arguments directly:
-- timestamp, event, sourceGUID, sourceName, sourceFlags, destGUID, destName, destFlags, spellId, ...
frame:SetScript("OnEvent", function(_, _, _, event, _, _, sourceFlags, _, _, _, spellId)
	if not active or not watched[event] then
		return
	end
	local entry = active.spells[spellId]
	if not entry then
		return
	end
	if bit.band(sourceFlags or 0, COMBATLOG_PLAYER) ~= 0 then
		return -- a player's own spell of the same id
	end

	local now = GetTime()
	local last = active.last[entry.id]
	-- Cast start, cast success and the auras of one cast arrive as several
	-- events; everything inside the window counts as the same cast.
	if last and now - last < entry.window then
		return
	end
	local store = active.store[entry.id]
	if not store then
		store = { first = {}, gaps = {} }
		active.store[entry.id] = store
	end
	if last then
		record(store.gaps, now - last, MAX_GAPS)
	else
		record(store.first, now - active.start, MAX_FIRST)
	end
	active.last[entry.id] = now
end)

function Observed:Start(boss)
	if not ns.db.observe then
		return
	end
	local _, _, difficulty = ns:GetDifficulty()
	local bossStore = ns.db.observed[boss.key]
	if not bossStore then
		bossStore = {}
		ns.db.observed[boss.key] = bossStore
	end
	if not bossStore[difficulty] then
		bossStore[difficulty] = {}
	end

	local spells = {}
	for _, phase in ipairs(boss.phases) do
		for _, ability in ipairs(phase.abilities) do
			if ability.timer and ability.spellId then
				local window = 2.5
				local cd = ability.timer.cd
				if cd and cd.min < 5 then
					window = cd.min / 2
				end
				local entry = { id = ability.spellId, window = window }
				spells[ability.spellId] = spells[ability.spellId] or entry
				for _, variant in ipairs(ability.spellIds or {}) do
					spells[variant] = spells[variant] or entry
				end
			end
		end
	end

	active = {
		boss = boss.key,
		start = GetTime(),
		spells = spells,
		last = {},
		store = bossStore[difficulty],
	}
	frame:RegisterEvent("COMBAT_LOG_EVENT_UNFILTERED")
end

function Observed:Stop()
	frame:UnregisterEvent("COMBAT_LOG_EVENT_UNFILTERED")
	active = nil
	ns:Refresh()
end

function Observed:IsActive()
	return active ~= nil
end

function Observed:Reset(bossKey)
	ns.db.observed[bossKey] = nil
end

local function stats(list)
	if not list or #list == 0 then
		return nil
	end
	local sorted = {}
	for i, v in ipairs(list) do
		sorted[i] = v
	end
	table.sort(sorted)
	local n = #sorted
	local median = n % 2 == 1 and sorted[(n + 1) / 2] or (sorted[n / 2] + sorted[n / 2 + 1]) / 2
	return { min = sorted[1], median = median, max = sorted[n], n = n }
end

-- { first = stats, gaps = stats } measured for a spell, or nil.
function Observed:Get(bossKey, difficulty, spellId)
	local store = ns.db.observed[bossKey]
	store = store and store[difficulty]
	store = store and store[spellId]
	if not store then
		return nil
	end
	local first, gaps = stats(store.first), stats(store.gaps)
	if not first and not gaps then
		return nil
	end
	return { first = first, gaps = gaps }
end

local function oneDecimal(n)
	return ("%.1f"):format(n)
end

-- "15.2 / 19.8-24.9 (6)": first cast, then shortest to longest gap and the number of gaps.
function Observed:Format(bossKey, difficulty, ability)
	-- Values written into the data by the calibration tool (per difficulty)
	-- win over live ones.
	local calibrated = ability.timer and ability.timer.observed
	calibrated = calibrated and calibrated[difficulty]
	if calibrated and (calibrated.first or calibrated.cd) then
		local parts = {}
		if calibrated.first then
			tinsert(parts, oneDecimal(calibrated.first.median))
		end
		if calibrated.cd then
			local cd = calibrated.cd
			if cd.max - cd.min < 0.05 then
				tinsert(parts, oneDecimal(cd.min))
			else
				tinsert(parts, oneDecimal(cd.min) .. "-" .. oneDecimal(cd.max))
			end
		end
		return table.concat(parts, " / ") .. " (" .. ns.L.OBSERVED_CALIBRATED .. ")"
	end
	if not ability.spellId then
		return nil
	end
	local seen = self:Get(bossKey, difficulty, ability.spellId)
	if not seen then
		return nil
	end
	local parts = {}
	if seen.first then
		tinsert(parts, oneDecimal(seen.first.median))
	end
	if seen.gaps then
		local gaps = seen.gaps
		if gaps.max - gaps.min < 0.05 then
			tinsert(parts, oneDecimal(gaps.min) .. " (" .. gaps.n .. ")")
		else
			tinsert(parts, oneDecimal(gaps.min) .. "-" .. oneDecimal(gaps.max) .. " (" .. gaps.n .. ")")
		end
	end
	return table.concat(parts, " / ")
end
