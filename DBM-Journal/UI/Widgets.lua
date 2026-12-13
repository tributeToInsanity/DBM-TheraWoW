local _, ns = ...

-- Small widget helpers shared by the journal window and the compact panel.
-- Everything here is plain 3.3.5a frame API: no mixins, no BackdropTemplate.
-- Widgets made from Blizzard templates are passed to ns.Skin, which gives
-- them the ElvUI look when ElvUI is loaded (UI/Skin.lua).

local UI = {}
ns.UI = UI

local counter = 0

-- Frames created from Blizzard templates need a global name, because the
-- templates look up their own regions through it.
function UI.Name(kind)
	counter = counter + 1
	return "DBMJournal" .. kind .. counter
end

UI.BACKDROP = {
	bgFile = "Interface\\ChatFrame\\ChatFrameBackground",
	edgeFile = "Interface\\Tooltips\\UI-Tooltip-Border",
	tile = true,
	tileSize = 16,
	edgeSize = 16,
	insets = { left = 4, right = 4, top = 4, bottom = 4 },
}

function UI.SetBackdrop(frame, r, g, b, a, borderR, borderG, borderB)
	frame:SetBackdrop(UI.BACKDROP)
	frame:SetBackdropColor(r or 0.05, g or 0.05, b or 0.07, a or 0.92)
	frame:SetBackdropBorderColor(borderR or 0.4, borderG or 0.4, borderB or 0.45)
end

-- A solid colour rectangle.
function UI.Fill(parent, layer, r, g, b, a)
	local texture = parent:CreateTexture(nil, layer or "BACKGROUND")
	texture:SetTexture(r, g, b, a)
	return texture
end

function UI.Text(parent, font, justify)
	local text = parent:CreateFontString(nil, "ARTWORK", font or "GameFontHighlight")
	text:SetJustifyH(justify or "LEFT")
	text:SetJustifyV("TOP")
	return text
end

function UI.Button(parent, label, width, height, onClick)
	local button = CreateFrame("Button", UI.Name("Button"), parent, "UIPanelButtonTemplate")
	button:SetWidth(width or 100)
	button:SetHeight(height or 22)
	button:SetText(label)
	if onClick then
		button:SetScript("OnClick", onClick)
	end
	ns.Skin:Apply("button", button)
	return button
end

function UI.CheckButton(parent, label, onClick)
	local name = UI.Name("Check")
	local check = CreateFrame("CheckButton", name, parent, "UICheckButtonTemplate")
	check:SetWidth(22)
	check:SetHeight(22)
	local text = _G[name .. "Text"]
	text:SetText(label)
	text:SetFontObject(GameFontHighlightSmall)
	check.text = text
	-- Make the label clickable too.
	check:SetHitRectInsets(0, -text:GetStringWidth() - 2, 0, 0)
	check:SetScript("OnClick", function(self)
		PlaySound(self:GetChecked() and "igMainMenuOptionCheckBoxOn" or "igMainMenuOptionCheckBoxOff")
		onClick(self, self:GetChecked() and true or false)
	end)
	ns.Skin:Apply("check", check)
	return check
end

-- A flat text button with a selected state, used for tabs, the boss list
-- and the role filter.
function UI.FlatButton(parent, width, height, font)
	local button = CreateFrame("Button", nil, parent)
	button:SetWidth(width)
	button:SetHeight(height)

	button.bg = UI.Fill(button, "BACKGROUND", 1, 1, 1, 0.06)
	button.bg:SetAllPoints(button)

	local highlight = UI.Fill(button, "HIGHLIGHT", 1, 1, 1, 0.10)
	highlight:SetAllPoints(button)

	button.label = UI.Text(button, font or "GameFontHighlightSmall", "CENTER")
	button.label:SetPoint("LEFT", button, "LEFT", 4, 0)
	button.label:SetPoint("RIGHT", button, "RIGHT", -4, 0)
	button.label:SetJustifyV("MIDDLE")
	button.label:SetHeight(height)

	function button:SetSelected(selected)
		self.selected = selected
		if selected then
			self.bg:SetTexture(1, 0.49, 0.04, 0.35)
			self.label:SetTextColor(1, 1, 1)
		else
			self.bg:SetTexture(1, 1, 1, 0.06)
			self.label:SetTextColor(0.85, 0.85, 0.85)
		end
	end
	button:SetSelected(false)
	return button
end

-- A vertically scrolling area. Returns the scroll frame and its content frame;
-- the content frame's height has to be set after it was filled.
function UI.ScrollArea(parent)
	local name = UI.Name("Scroll")
	local scroll = CreateFrame("ScrollFrame", name, parent, "UIPanelScrollFrameTemplate")
	local content = CreateFrame("Frame", nil, scroll)
	content:SetWidth(100)
	content:SetHeight(1)
	scroll:SetScrollChild(content)
	scroll.bar = _G[name .. "ScrollBar"]
	ns.Skin:Apply("scrollbar", scroll.bar)
	return scroll, content
end

-- Saves and restores a movable frame's position in a settings table. The
-- anchor is always TOPLEFT relative to the screen's bottom left corner, in
-- the frame's own scale, so it survives scale changes.
function UI.SavePosition(frame, store)
	local left, top = frame:GetLeft(), frame:GetTop()
	if left and top then
		store.x, store.y = left, top
	end
end

function UI.RestorePosition(frame, store, defaultPoint, defaultX, defaultY)
	frame:ClearAllPoints()
	if store.x and store.y then
		frame:SetPoint("TOPLEFT", UIParent, "BOTTOMLEFT", store.x, store.y)
	else
		frame:SetPoint(defaultPoint, UIParent, defaultPoint, defaultX, defaultY)
	end
end

-- Changes the scale while keeping the top left corner where it is.
function UI.SetScaleKeepingCorner(frame, store, scale)
	local old = frame:GetScale()
	local left, top = frame:GetLeft(), frame:GetTop()
	frame:SetScale(scale)
	if left and top then
		store.x, store.y = left * old / scale, top * old / scale
		frame:ClearAllPoints()
		frame:SetPoint("TOPLEFT", UIParent, "BOTTOMLEFT", store.x, store.y)
	end
	store.scale = scale
end

function UI.MakeMovable(frame, handle, store)
	frame:SetMovable(true)
	frame:SetClampedToScreen(true)
	handle:EnableMouse(true)
	handle:RegisterForDrag("LeftButton")
	handle:SetScript("OnDragStart", function()
		frame:StartMoving()
	end)
	handle:SetScript("OnDragStop", function()
		frame:StopMovingOrSizing()
		-- Positions are kept in our own saved variables, not in layout-cache.txt.
		frame:SetUserPlaced(false)
		UI.SavePosition(frame, store)
	end)
end

-- Spell tooltip for an ability row.
function UI.ShowAbilityTooltip(owner, ability, difficulty)
	local L = ns.L
	GameTooltip:SetOwner(owner, "ANCHOR_RIGHT")
	local spellId = ns:GetAbilitySpell(ability, difficulty)
	if spellId and GetSpellInfo(spellId) then
		GameTooltip:SetHyperlink("spell:" .. spellId)
		GameTooltip:AddLine(" ")
		GameTooltip:AddLine(L.TIP_SPELL_ID:format(spellId), 0.5, 0.5, 0.5)
		GameTooltip:AddLine(L.TIP_SHIFT_CLICK, 0.5, 0.5, 0.5)
	else
		GameTooltip:AddLine(ns:GetAbilityName(ability), 1, 1, 1)
		GameTooltip:AddLine(ability.text, nil, nil, nil, true)
	end
	if ability.arrow then
		GameTooltip:AddLine(L["TIP_ARROW_" .. ability.arrow.mode], 0.5, 0.5, 0.5)
	end
	GameTooltip:Show()
end

function UI.LinkAbility(ability, difficulty)
	local spellId = ns:GetAbilitySpell(ability, difficulty)
	local link = spellId and GetSpellLink(spellId)
	if link and IsShiftKeyDown() then
		ChatEdit_InsertLink(link)
	end
end

local ROLE_COLORS = {
	tank = "ff6699ff",
	healer = "ff66dd66",
	melee = "ffff9944",
	ranged = "ffcc88ff",
}

-- "Tank, Healer" in role colours; "everyone" when the ability has no roles.
function UI.RoleText(ability)
	local L = ns.L
	if #ability.roles == 0 then
		return "|cffaaaaaa" .. L.EVERYONE .. "|r"
	end
	local parts = {}
	for _, role in ipairs(ability.roles) do
		tinsert(parts, "|c" .. ROLE_COLORS[role] .. L["ROLE_" .. role] .. "|r")
	end
	return table.concat(parts, ", ")
end
