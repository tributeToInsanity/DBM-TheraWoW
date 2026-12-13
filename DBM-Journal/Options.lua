local _, ns = ...
local L = ns.L

-- Options panel inside the DBM options window ("Options" tab). DBM-GUI loads
-- on demand, so the panel is built when DBM opens its window the first time.
-- The widget calls follow DBM-SpellTimers and DBM-GUI's own option panels.

local Options = {}
ns.Options = Options

local function round(value, step)
	return math.floor(value / step + 0.5) * step
end

local function check(area, label, get, set)
	local button = area:CreateCheckButton(label, true)
	button:SetScript("OnShow", function(self)
		self:SetChecked(get())
	end)
	button:SetScript("OnClick", function(self)
		set(self:GetChecked() and true or false)
	end)
	return button
end

local function slider(area, label, get, set)
	local widget = area:CreateSlider(label, 0.5, 1.5, 0.05, 200)
	widget:SetScript("OnShow", function(self)
		self:SetValue(get())
	end)
	widget:HookScript("OnValueChanged", function(self)
		local value = round(self:GetValue(), 0.05)
		if math.abs(value - get()) > 0.001 then
			set(value)
		end
	end)
	return widget
end

local function build()
	if Options.panel or not DBM_GUI then
		return
	end
	local db = ns.db
	local panel = DBM_GUI:CreateNewPanel(L.OPT_PANEL, "option")
	Options.panel = panel

	-- Role
	local roleArea = panel:CreateArea(L.OPT_AREA_ROLE)
	local hint = roleArea:CreateText(L.OPT_ROLE_HINT, nil, true, GameFontHighlightSmall, "LEFT")
	-- CreateText returns the font string; the frame it sits on has the same name without "Text".
	local hintFrame = _G[hint:GetName():sub(1, -5)]
	hintFrame:SetPoint("TOPLEFT", roleArea.frame, "TOPLEFT", 15, -12)
	local roles = { { text = L.ROLE_auto, value = "auto" } }
	for _, role in ipairs(ns.ROLES) do
		tinsert(roles, { text = L["ROLE_" .. role], value = role })
	end
	local roleDropdown = roleArea:CreateDropdown(L.OPT_ROLE, roles, nil, db.role, function(value)
		ns:SetRole(value)
	end, 140)
	roleDropdown:SetPoint("TOPLEFT", hintFrame, "BOTTOMLEFT", -18, -24)
	roleDropdown:SetScript("OnShow", function(self)
		self:SetSelectedValue(ns.db.role)
	end)

	-- Focus mode and arrows
	local focusArea = panel:CreateArea(L.OPT_AREA_FOCUS)
	check(focusArea, L.OPT_FOCUS, function()
		return ns.Focus:IsEnabled()
	end, function(value)
		ns.Focus:SetEnabled(value)
	end)
	local arrows = check(focusArea, L.OPT_ARROWS, function()
		return db.arrows
	end, function(value)
		db.arrows = value
	end)
	local focusHint = focusArea:CreateText(L.OPT_FOCUS_HINT, nil, false, GameFontHighlightSmall, "LEFT")
	_G[focusHint:GetName():sub(1, -5)]:SetPoint("TOPLEFT", arrows, "BOTTOMLEFT", 6, -4)

	-- Journal window
	local general = panel:CreateArea(L.OPT_AREA_GENERAL)
	local observe = check(general, L.OPT_OBSERVE, function()
		return db.observe
	end, function(value)
		db.observe = value
	end)
	local mainScale = slider(general, L.OPT_SCALE, function()
		return db.main.scale
	end, function(value)
		ns.Main:SetScale(value)
	end)
	local lastCheck = observe
	if ns.Skin:IsAvailable() then
		lastCheck = check(general, L.OPT_ELVUI, function()
			return db.elvui
		end, function(value)
			ns.Skin:SetEnabled(value)
		end)
	end
	mainScale:SetPoint("TOPLEFT", lastCheck, "BOTTOMLEFT", 12, -24)
	mainScale.myheight = 60

	local open = general:CreateButton(L.OPT_OPEN, 150, 20, function()
		ns.Main:Open()
	end)
	open.myheight = 0
	open:SetPoint("TOPRIGHT", general.frame, "TOPRIGHT", -15, -15)
	local reset = general:CreateButton(L.OPT_RESET_POS, 150, 20, function()
		ns.Main:ResetPosition()
		ns.Compact:ResetPosition()
		ns:Print(L.SLASH_RESET)
	end)
	reset.myheight = 0
	reset:SetPoint("TOPRIGHT", open, "BOTTOMRIGHT", 0, -6)

	-- Compact panel
	local compact = panel:CreateArea(L.OPT_AREA_COMPACT)
	check(compact, L.OPT_COMPACT_ENABLED, function()
		return db.compact.enabled
	end, function(value)
		db.compact.enabled = value
		ns:Refresh()
	end)
	check(compact, L.OPT_COMPACT_TARGET, function()
		return db.compact.onTarget
	end, function(value)
		db.compact.onTarget = value
	end)
	local onPull = check(compact, L.OPT_COMPACT_PULL, function()
		return db.compact.onPull
	end, function(value)
		db.compact.onPull = value
	end)

	local modes = {}
	for _, mode in ipairs({ "show", "shrink", "hide" }) do
		tinsert(modes, { text = L["OPT_COMBAT_" .. mode], value = mode })
	end
	local combat = compact:CreateDropdown(L.OPT_COMPACT_COMBAT, modes, nil, db.compact.combat, function(value)
		db.compact.combat = value
	end, 190)
	combat:SetPoint("TOPLEFT", onPull, "BOTTOMLEFT", -8, -20)
	combat:SetScript("OnShow", function(self)
		self:SetSelectedValue(ns.db.compact.combat)
	end)

	local compactScale = slider(compact, L.OPT_COMPACT_SCALE, function()
		return db.compact.scale
	end, function(value)
		ns.Compact:SetScale(value)
	end)
	compactScale:SetPoint("TOPLEFT", combat, "BOTTOMLEFT", 20, -22)
	compactScale.myheight = 70

	local test = compact:CreateButton(L.OPT_TEST_COMPACT, 150, 20, function()
		ns.Compact:Show(ns.Main:GetSelection(), true)
	end)
	test.myheight = 0
	test:SetPoint("TOPRIGHT", compact.frame, "TOPRIGHT", -15, -15)
end

function Options:Register()
	if DBM_GUI and IsAddOnLoaded("DBM-GUI") then
		build() -- the options window was opened before we logged in
	else
		DBM:RegisterOnGuiLoadCallback(build, 20)
	end
end

function Options:Open()
	if not IsAddOnLoaded("DBM-GUI") then
		DBM:LoadGUI() -- loads DBM-GUI, shows the window and runs build()
	else
		DBM_GUI:ShowHide(true)
	end
	local window = DBM_GUI_OptionsFrame
	if not window or not self.panel then
		return -- DBM-GUI is disabled or failed to load; DBM printed the reason
	end
	-- Our panel lives on the "Options" tab, which is the second one.
	window.tabs[2].selection = self.panel.frame
	window:ShowTab(2)
	window:DisplayFrame(self.panel.frame)
end
