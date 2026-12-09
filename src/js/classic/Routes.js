Ext.Loader.setPath('Tualo.VoteManagerApplication.lazy', './votemanager-application');

Ext.define('Tualo.routes.VoteManagerApplication', {
    statics: {
        canRead: async function () {
            const response = await fetch('./votemanager-application/access');
            if (!response.ok) {
                throw new Error('Bewerbungsberechtigung konnte nicht geprüft werden.');
            }
            const data = await response.json();
            if (!data.success || typeof data.canRead !== 'boolean') {
                throw new Error('Bewerbungsberechtigung konnte nicht geprüft werden.');
            }
            return data.canRead;
        },
        load: async function () {
            return await Tualo.routes.VoteManagerApplication.canRead()
                ? [{ name: 'Bewerbungen', path: '#votemanager-application' }] : [];
        }
    },
    url: 'votemanager-application',
    handler: {
        action: function () {
            Ext.getApplication().addView('Tualo.VoteManagerApplication.lazy.Editor');
        },
        before: async function (action) {
            try {
                if (await Tualo.routes.VoteManagerApplication.canRead()) {
                    action.resume();
                    return;
                }
                Ext.Msg.alert('Bewerbungen', 'Keine Berechtigung für Bewerbungen.');
            } catch (error) {
                Ext.Msg.alert('Bewerbungen', Ext.String.htmlEncode(error.message));
            }
            action.stop();
        }
    }
});
