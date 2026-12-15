Ext.define('Tualo.VoteManagerApplication.lazy.Editor', {
    extend: 'Tualo.VoteManagerApplication.RecordEditor',

    actionButtons: function (data, email, submit) {
        if (!data.decisionDialogs) {
            return [];
        }
        return ['reject', 'accept'].map(decision => {
            const dialog = data.decisionDialogs[decision];
            return {
                text: Ext.String.htmlEncode(dialog.confirm),
                handler: () => this.confirmAction(dialog, () => submit('decision', { decision: decision }, dialog.title))
            };
        });
    }
});
