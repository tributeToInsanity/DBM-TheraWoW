local _, ns = ...
local L, UI = ns.L, ns.UI

-- The compact panel: the boss summary and the few abilities that matter
-- most for the player's role. It opens by itself when a boss is targeted or
-- pulled and can shrink or hide while in combat.

local Compact = {}
ns.Compact = Compact

local WIDTH = 290
local PAD = 8
local ICON_SIZE = 20
local TEXT_X = PAD + ICON_SIZE + 6
local TEXT_WIDTH = WIDTH - TEXT_X - PAD

-- Bosses whose panel the player closed; cleared when that encounter ends.
local dismissed = {}

local function inCombat()
	return UnitAffectingCombat("player") and true or false
end

---------------------------------------------------------------------------
--  Frame
---------------------------------------------------------------------------

local function createRow(parent)
	local row = CreateFrame("Button", nil, parent)
	row:SetWidth(WIDTH - 2 * PAD + 4)
	row.icon = row:CreateTexture(nil, "ARTWORK")
	row.icon:SetWidth(ICON_SIZE)
	row.icon:SetHeight(ICON_SIZE)
	row.icon:SetPoint("TOPLEFT", row, "TOPLEFT", 2, -1)
	row.icon:SetTexCoord(0.07, 0.93, 0.07, 0.93)
	row.name = UI.Text(row, "GameFontNormal")
	row.name:SetPoint("TOPLEFT", row, "TOPLEFT", ICON_SIZE + 8, -1)
	row.name:SetWidth(TEXT_WIDTH)
	row.body = UI.Text(row, "GameFontHighlightSmall")
	row.body:SetWidth(TEXT_WIDTH)
	local highlight = UI.Fill(row, "HIGHLIGHT", 1, 1, 1, 0.08)
	highlight:SetAllPoints(row)
	row:SetScript("OnEnter", function(self)
		UI.ShowAbilityTooltip(self, self.ability, self.difficulty)
	end)
	row:SetScript("OnLeave", function()
		GameTooltip:Hide()
	end)
	row:SetScript("OnClick", function(self)
		UI.LinkAbility(self.ability, self.difficulty)
	end)
	return row
end

function Compact:Create()
	local db = ns.db.compact

	local frame = CreateFrame("Frame", "DBMJournalCompactFrame", UIParent)
	self.frame = frame
	frame:Hide()
	frame:SetWidth(WIDTH)
	frame:SetHeight(60)
	frame:SetFrameStrata("MEDIUM")
	UI.SetBackdrop(frame, 0.03, 0.03, 0.05, 0.85)
	ns.Skin:Apply("window", frame)
	frame:SetScale(db.scale)
	UI.RestorePosition(frame, db, "TOPRIGHT", -230, -180)
	UI.MakeMovable(frame, frame, db)

	-- The title opens the journal on this boss and is a drag handle as well.
	local title = CreateFrame("Button", nil, frame)
	self.title = title
	title:SetPoint("TOPLEFT", frame, "TOPLEFT", PAD, -6)
	title:SetPoint("TOPRIGHT", frame, "TOPRIGHT", -24, -6)
	title:SetHeight(16)
	title.text = UI.Text(title, "GameFontNormal")
	title.text:SetAllPoints(title)
	title.text:SetJustifyV("MIDDLE")
	UI.MakeMovable(frame, title, db)
	title:SetScript("OnClick", function()
		if Compact.entry then
			ns.Main:Open(Compact.entry)
		end
	end)
	title:SetScript("OnEnter", function(button)
		GameTooltip:SetOwner(button, "ANCHOR_TOPLEFT")
		GameTooltip:AddLine(L.TIP_OPEN_JOURNAL, 1, 1, 1)
		GameTooltip:Show()
	end)
	title:SetScript("OnLeave", function()
		GameTooltip:Hide()
	end)

	local close = CreateFrame("Button", "DBMJournalCompactFrameClose", frame, "UIPanelCloseButton")
	close:SetWidth(24)
	close:SetHeight(24)
	close:SetPoint("TOPRIGHT", frame, "TOPRIGHT", 0, 0)
	close:SetScript("OnClick", function()
		if Compact.entry then
			dismissed[Compact.entry.boss.key] = true
		end
		frame:Hide()
	end)
	ns.Skin:Apply("close", close)

	self.context = UI.Text(frame, "GameFontDisableSmall")
	self.context:SetWidth(WIDTH - 2 * PAD)
	self.summary = UI.Text(frame, "GameFontHighlightSmall")
	self.summary:SetWidth(WIDTH - 2 * PAD)
	self.none = UI.Text(frame, "GameFontDisableSmall")
	self.none:SetWidth(WIDTH - 2 * PAD)
	self.none:SetText(L.COMPACT_NONE)
	self.rows = {}
end

---------------------------------------------------------------------------
--  Update
---------------------------------------------------------------------------

function Compact:Update()
	local frame, entry = self.frame, self.entry
	if not frame or not entry then
		return
	end
	local db = ns.db.compact
	if not self.manual and not db.enabled then
		frame:Hide()
		return
	end

	local boss = entry.boss
	local role = ns:GetRole()
	local size, heroic, difficulty = ns:GetDifficulty()
	local shrunk = self.shrunk

	self.title.text:SetText(boss.name)
	local y = 26

	local function place(text, value)
		text:SetText(value)
		text:ClearAllPoints()
		text:SetPoint("TOPLEFT", frame, "TOPLEFT", PAD, -y)
		text:Show()
		y = y + text:GetStringHeight() + 6
	end

	if shrunk then
		self.context:Hide()
		self.summary:Hide()
	else
		place(self.context, L["ROLE_" .. role] .. " - " .. L["DIFF_" .. difficulty])
		place(self.summary, boss.summary)
	end

	local abilities = ns:GetImportantAbilities(boss, role, size, heroic, db.max)
	for index, ability in ipairs(abilities) do
		local row = self.rows[index]
		if not row then
			row = createRow(frame)
			self.rows[index] = row
		end
		row.ability, row.difficulty = ability, difficulty
		row.icon:SetTexture(ns:GetAbilityIcon(ability, difficulty))
		row.name:SetText(ns:GetAbilityName(ability))
		local height = ICON_SIZE + 2
		if shrunk then
			row.body:Hide()
		else
			row.body:SetText(ability.text)
			row.body:ClearAllPoints()
			row.body:SetPoint("TOPLEFT", row, "TOPLEFT", ICON_SIZE + 8, -15)
			row.body:Show()
			height = math.max(height, 15 + row.body:GetStringHeight() + 3)
		end
		row:SetHeight(height)
		row:ClearAllPoints()
		row:SetPoint("TOPLEFT", frame, "TOPLEFT", PAD - 2, -y)
		row:Show()
		y = y + height + 3
	end
	for index = #abilities + 1, #self.rows do
		self.rows[index]:Hide()
	end

	if #abilities == 0 then
		place(self.none, L.COMPACT_NONE)
	else
		self.none:Hide()
	end

	frame:SetHeight(y + PAD - 2)
end

---------------------------------------------------------------------------
--  Public
---------------------------------------------------------------------------

-- manual: opened by the player ("/dbmj compact"). A manual panel ignores the
-- automatic options and stays until it is closed.
function Compact:Show(entry, manual)
	if not entry then
		return
	end
	if not self.frame then
		self:Create()
	end
	self.entry = entry
	self.manual = manual and true or false
	if manual then
		self.shrunk = false
		dismissed[entry.boss.key] = nil
	end
	self.frame:Show()
	self:Update()
end

function Compact:IsShowing(entry)
	return self.frame and self.frame:IsShown() and self.entry and self.entry.boss == entry.boss
end

-- reason: "target" (the player targets the boss) or "pull" (the fight started).
function Compact:OnEncounter(entry, reason)
	local db = ns.db.compact
	if self:IsShowing(entry) then
		if reason == "pull" then
			self.reason = "pull"
			self:OnCombat(true)
		end
		return
	end
	if not db.enabled or dismissed[entry.boss.key] then
		return
	end
	if (reason == "target" and not db.onTarget) or (reason == "pull" and not db.onPull) then
		return
	end
	local fighting = reason == "pull" or inCombat()
	if fighting and db.combat == "hide" then
		return
	end
	self.reason = reason
	self.shrunk = fighting and db.combat == "shrink"
	self:Show(entry, false)
end

-- The player dropped the target: a panel that was only opened by targeting goes away again.
function Compact:OnTargetLost()
	if self.frame and self.frame:IsShown() and not self.manual and self.reason == "target" and not inCombat() then
		self.frame:Hide()
	end
end

function Compact:OnEncounterEnd(entry)
	dismissed[entry.boss.key] = nil
	if self:IsShowing(entry) and not self.manual then
		self.frame:Hide()
	end
end

function Compact:OnCombat(fighting)
	if not self.frame or not self.frame:IsShown() or self.manual then
		return
	end
	local mode = ns.db.compact.combat
	if fighting then
		if mode == "hide" then
			self.frame:Hide()
		elseif mode == "shrink" and not self.shrunk then
			self.shrunk = true
			self:Update()
		end
	elseif self.shrunk then
		self.shrunk = false
		self:Update()
	end
end

function Compact:SetScale(scale)
	local db = ns.db.compact
	scale = math.max(0.5, math.min(1.5, scale))
	if self.frame then
		UI.SetScaleKeepingCorner(self.frame, db, scale)
	else
		db.scale = scale
	end
end

function Compact:ResetPosition()
	local db = ns.db.compact
	db.x, db.y, db.scale = nil, nil, 1
	if self.frame then
		self.frame:SetScale(1)
		UI.RestorePosition(self.frame, db, "TOPRIGHT", -230, -180)
	end
end
