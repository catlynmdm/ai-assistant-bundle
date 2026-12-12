/*
 * Catlyn AI Assistant – entry point in the classic admin (/admin).
 * Adds "AI Assistant" to the Tools menu (Settings if there is none) and opens it in a tab.
 */
catlyn.registerNS("catlyn.aiAssistant.panel");

catlyn.aiAssistant.panel = Class.create({
    tabId: "catlyn_ai_assistant",

    initialize: function () {
        var tabPanel = Ext.getCmp("catlyn_panel_tabs");
        var existing = Ext.getCmp(this.tabId);
        if (existing) {
            tabPanel.setActiveItem(existing);
            return;
        }

        this.panel = new Ext.Panel({
            id: this.tabId,
            title: "AI Assistant",
            iconCls: "catlyn_ai_assistant_nav_icon",
            border: false,
            layout: "fit",
            closable: true,
            html: '<iframe src="/admin/catlyn/ai-assistant?embed=1" title="AI Assistant" ' +
                'style="width:100%;height:100%;border:0;display:block;background:#f4f7fb"></iframe>'
        });

        tabPanel.add(this.panel);
        tabPanel.setActiveItem(this.panel);
        this.panel.on("destroy", function () {
            catlyn.globalmanager.remove("catlyn_ai_assistant");
        });
        catlyn.layout.refresh();
    }
});

document.addEventListener(catlyn.events.preMenuBuild, function (e) {
    var user = catlyn.globalmanager.get("user");
    var menu = e.detail.menu;
    var target = menu.extras || menu.settings;
    if (!user || !target || !(user.admin || user.isAllowed("catlyn_ai_assistant") || user.isAllowed("catlyn_ai_assistant_admin"))) {
        return;
    }

    target.items.push({
        text: "AI Assistant",
        iconCls: "catlyn_ai_assistant_nav_icon",
        itemId: "catlyn_menu_ai_assistant",
        handler: function () {
            var open = catlyn.globalmanager.get("catlyn_ai_assistant");
            if (open) {
                open.initialize();
            } else {
                catlyn.globalmanager.add("catlyn_ai_assistant", new catlyn.aiAssistant.panel());
            }
        }
    });
});
