Ext.define('Tualo.VoteManagerApplication.lazy.Editor', {
    extend: 'Ext.grid.Panel',
    title: 'Bewerbungen',
    columns: [
        { text: 'E-Mail', dataIndex: 'email', flex: 2, sortable: false, renderer: Ext.String.htmlEncode },
        { text: 'Status', dataIndex: 'state', flex: 1, sortable: false, renderer: Ext.String.htmlEncode },
        { text: 'Änderung', dataIndex: 'updated_at', flex: 1, sortable: false, renderer: Ext.String.htmlEncode },
        { text: 'Nutzer', dataIndex: 'last_updated_by', flex: 1, sortable: false, renderer: Ext.String.htmlEncode }
    ],

    beforeDestroy: function () {
        this.editorWindow?.destroy();
        this.callParent(arguments);
    },

    initComponent: function () {
        const view = this;
        view.store = Ext.create('Ext.data.Store', {
            autoDestroy: true,
            fields: ['email', 'state'],
            pageSize: 50,
            proxy: {
                type: 'ajax',
                url: './votemanager-application/records',
                reader: { type: 'json', rootProperty: 'data', totalProperty: 'total', messageProperty: 'msg' },
                listeners: {
                    exception: function (proxy, response) {
                        view.showError(view.requestError(response.status, Ext.decode(response.responseText, true)));
                    }
                }
            }
        });
        view.tbar = [{
            xtype: 'textfield',
            emptyText: 'E-Mail suchen',
            maxLength: 255,
            listeners: {
                change: {
                    buffer: 350,
                    fn: function (field, value) {
                        view.store.getProxy().setExtraParam('search', value);
                        view.store.loadPage(1);
                    }
                }
            }
        }, {
            xtype: 'button',
            itemId: 'openApplication',
            text: 'Öffnen',
            disabled: true,
            handler: function () {
                const record = view.getSelection()[0];
                if (record) {
                    view.openEditor(record.get('email'));
                }
            }
        }];
        view.bbar = { xtype: 'pagingtoolbar', store: view.store, displayInfo: true };
        view.callParent(arguments);
        view.on('afterrender', function () { view.store.loadPage(1); }, view, { single: true });
        view.on('selectionchange', function (model, records) {
            view.down('#openApplication').setDisabled(records.length !== 1);
        });
        view.on('itemdblclick', function (grid, record) {
            view.openEditor(record.get('email'));
        });
    },

    requestError: function (status, data) {
        return new Error(data?.msg || (status === 403 ? 'Keine Berechtigung für Bewerbungen.' : 'Die Anfrage ist fehlgeschlagen.'));
    },

    request: async function (url, options) {
        const response = await fetch('./votemanager-application/' + url, options);
        const data = Ext.decode(await response.text(), true);
        if (!response.ok || !data?.success) {
            throw this.requestError(response.status, data);
        }
        return data;
    },

    showError: function (error) {
        Ext.Msg.alert('Bewerbungen', Ext.String.htmlEncode(error.message));
    },

    fieldConfig: function (field, editable) {
        const label = Ext.String.htmlEncode(field.field_label);
        console.log('fieldConfig', arguments)
        const config = {
            xtype: 'textfield',
            name: field.field_name,
            fieldLabel: label + (field.required ? ' *' : ''),
            labelAlign: 'top',
            anchor: '100%',
            allowBlank: !field.required || !editable,
            readOnly: !editable,
            value: field.value === null ? '' : String(field.value)
        };
        if (typeof Ext.ClassManager.getByAlias('widget.' + field.field_type) == 'function') {
            config.xtype = field.field_type;
        } else {
            switch (field.field_type) {
                case 'langtext':
                    config.xtype = 'textareafield';
                    break;
                case 'date':
                    config.emptyText = 'JJJJ-MM-TT';
                    break;
                case 'boolean':
                    if (field.value === true || field.value === 1) {
                        config.value = '1';
                    } else if (field.value === false || field.value === 0) {
                        config.value = '0';
                    }
                    if (!['', '0', '1'].includes(config.value)) {
                        throw new Error('Ungültiger gespeicherter Wert für: ' + field.field_label);
                    }
                    config.xtype = 'combobox';
                    config.queryMode = 'local';
                    config.editable = false;
                    config.valueField = 'value';
                    config.displayField = 'label';
                    config.store = {
                        fields: ['value', 'label'],
                        data: [
                            ...(!field.required ? [{ value: '', label: 'Nicht angegeben' }] : []),
                            { value: '1', label: 'Ja' },
                            { value: '0', label: 'Nein' }
                        ]
                    };
                    break;
            }
        }
        return config;
    },

    formItems: function (fields, canWrite) {
        const items = [];
        const sections = new Map();
        fields.forEach(field => {
            const config = this.fieldConfig(field, canWrite && field.editable);
            const section = field.field_section;
            if (!section) {
                items.push(config);
                return;
            }
            if (!sections.has(section)) {
                const fieldset = { xtype: 'fieldset', title: Ext.String.htmlEncode(section), items: [] };
                sections.set(section, fieldset);
                items.push(fieldset);
            }
            sections.get(section).items.push(config);
        });
        return items;
    },

    openEditor: async function (email) {
        if (this.opening || this.editorWindow) {
            return;
        }
        this.opening = true;
        try {
            const data = await this.request('record?' + new URLSearchParams({ email: email }));
            if (!this.destroyed) {
                this.showEditor(email, data);
            }
        } catch (error) {
            this.showError(error);
        } finally {
            this.opening = false;
        }
    },

    showEditor: function (email, data) {
        const view = this;
        const editorSize = function () {
            const viewport = Ext.getBody().getViewSize();
            return { width: Math.round(viewport.width * 0.8), height: Math.round(viewport.height * 0.8) };
        };
        const items = view.formItems(data.fields, data.canWrite);
        const form = Ext.create('Ext.form.Panel', {
            scrollable: true,
            bodyPadding: 12,
            items: items.length ? items : [{ xtype: 'component', html: 'Es sind keine sichtbaren Felder konfiguriert.' }]
        });
        let submitting = false;
        const decide = function (decision) {
            if (submitting) {
                return;
            }
            const dialog = data.decisionDialogs[decision];
            const encode = Ext.String.htmlEncode;
            Ext.Msg.show({
                title: encode(dialog.title),
                message: encode(dialog.message),
                buttons: Ext.Msg.YESNO,
                buttonText: { yes: encode(dialog.confirm), no: encode(dialog.cancel) },
                icon: Ext.Msg.QUESTION,
                fn: async function (answer) {
                    if (answer !== 'yes' || window.destroyed || submitting) {
                        return;
                    }
                    submitting = true;
                    window.setLoading(encode(dialog.title));
                    try {
                        await view.request('decision', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ email: email, version: data.version, decision: decision })
                        });
                        if (!window.destroyed) {
                            window.close();
                        }
                        if (!view.destroyed) {
                            view.store.reload();
                        }
                    } catch (error) {
                        view.showError(error);
                    } finally {
                        submitting = false;
                        if (!window.destroyed) {
                            window.setLoading(false);
                        }
                    }
                }
            });
        };
        const window = Ext.create('Ext.window.Window', {
            title: 'Bewerbung: ' + Ext.String.htmlEncode(email),
            modal: true,
            ...editorSize(),
            layout: 'fit',
            items: [form],
            listeners: { destroy: function () { view.editorWindow = null; } },
            buttons: [
                {
                    text: 'Ablehnen',
                    hidden: !data.decisionDialogs,
                    handler: function () { decide('reject'); }
                },
                {
                    text: 'Annehmen',
                    hidden: !data.decisionDialogs,
                    handler: function () { decide('accept'); }
                },
                {
                    text: 'Speichern',
                    hidden: !data.canWrite || !data.fields.some(field => field.editable),
                    handler: async function (button) {
                        if (submitting || !form.isValid()) {
                            return;
                        }
                        const changes = Object.create(null);
                        form.getForm().getFields().each(function (input) {
                            if (!input.readOnly && input.isDirty()) {
                                changes[input.getName()] = String(input.getValue() ?? '');
                            }
                        });
                        if (!Object.keys(changes).length) {
                            window.close();
                            return;
                        }
                        submitting = true;
                        window.setLoading('Speichern …');
                        button.setDisabled(true);
                        try {
                            await view.request('record', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ email: email, version: data.version, changes: changes })
                            });
                            if (!window.destroyed) {
                                window.close();
                            }
                            if (!view.destroyed) {
                                view.store.reload();
                            }
                        } catch (error) {
                            view.showError(error);
                        } finally {
                            submitting = false;
                            if (!window.destroyed) {
                                window.setLoading(false);
                                button.setDisabled(false);
                            }
                        }
                    }
                }, {
                    text: 'Schließen',
                    handler: function () { window.close(); }
                }]
        });
        window.mon(Ext.GlobalEvents, 'resize', function () {
            window.setSize(editorSize());
            window.center();
        });
        view.editorWindow = window;
        window.show();
    }
});
