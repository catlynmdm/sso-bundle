/*
 * Classic /admin integration: adds "Single sign-on" and "Login logs" under Settings.
 * The pages open in a tab and render in compact (embed) mode.
 */
catlyn.registerNS('catlyn.sso.classicAdmin');

catlyn.sso.classicAdmin = Class.create({
    initialize: function () {
        document.addEventListener(catlyn.events.preMenuBuild, this.onMenu.bind(this));
    },

    open: function (id, path, title, iconCls) {
        catlyn.helpers.openGenericIframeWindow(id, path + '?embed=1', iconCls, title);
    },

    onMenu: function (e) {
        var menu = e.detail.menu;
        var user = catlyn.globalmanager.get('user');
        if (!menu || !menu.settings || !user) {
            return;
        }

        var items = [];
        if (user.isAllowed('catlyn_sso_settings')) {
            items.push({
                text: 'Single sign-on',
                iconCls: 'catlyn_sso_nav_icon',
                itemId: 'catlyn_menu_settings_sso',
                handler: this.open.bind(this, 'catlyn_sso_settings', '/catlyn/settings/sso', 'Single sign-on', 'catlyn_sso_nav_icon')
            });
        }
        if (user.isAllowed('catlyn_sso_logs')) {
            items.push({
                text: 'Login logs',
                iconCls: 'catlyn_sso_nav_icon_logs',
                itemId: 'catlyn_menu_settings_sso_logs',
                handler: this.open.bind(this, 'catlyn_sso_logs', '/catlyn/settings/sso/logs', 'Login logs', 'catlyn_sso_nav_icon_logs')
            });
        }
        if (!items.length) {
            return;
        }

        var settingsItems = menu.settings.items || (menu.settings.items = []);
        var usersEntry = settingsItems.find(function (item) {
            return item && item.itemId === 'catlyn_menu_settings_users';
        });

        if (usersEntry && usersEntry.menu && usersEntry.menu.items) {
            usersEntry.menu.items.push('-');
            usersEntry.menu.items.push.apply(usersEntry.menu.items, items);
            return;
        }

        // no Users/Roles menu for this user, so give SSO its own entry
        settingsItems.push({
            text: 'Single sign-on',
            iconCls: 'catlyn_sso_nav_icon',
            itemId: 'catlyn_menu_settings_sso_group',
            hideOnClick: false,
            menu: {cls: 'catlyn_navigation_flyout', shadow: false, items: items}
        });
    }
});

new catlyn.sso.classicAdmin();
