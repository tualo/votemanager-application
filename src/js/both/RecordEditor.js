Ext.define('Tualo.VoteManagerApplication.RecordEditor', {
    extend: 'Ext.grid.Panel',
    requires: ['Ext.grid.filters.Filters'],
    plugins: [{ ptype: 'gridfilters' }],
    title: 'Bewerbungen',
    routePath: './votemanager-application/',
    editorTitle: 'Bewerbung',
    columns: [
        { text: 'E-Mail', dataIndex: 'email', flex: 2, sortable: false, renderer: Ext.String.htmlEncode },

        { text: 'Status', dataIndex: 'state', flex: 1, sortable: false, renderer: Ext.String.htmlEncode },
        {
            text: 'Änderung',
            dataIndex: 'updated_at',
            flex: 1,
            sortable: false,
            renderer: function (value, metadata, record) {
                const text = Ext.String.htmlEncode(value);
                const email = record.get('email');
                return value && email && record.get('last_updated_by') === email
                    ? '<strong>' + text + '</strong>'
                    : text;
            }
        },
        { text: 'Nutzer', dataIndex: 'last_updated_by', flex: 1, sortable: false, renderer: Ext.String.htmlEncode },
        {
            xtype: 'widgetcolumn',
            text: 'Posteingang',
            width: 80,
            sortable: false,
            stopSelection: true,
            onWidgetAttach: function (column, widget, record) {
                widget.setVisible(record.get('has_inbox_mail'));
            },
            widget: {
                xtype: 'glyphtool',
                glyphPrefix: 'fa fa-',
                glyph: 'envelope',
                // glyph: 'xf0e0@FontAwesome', // envelope icon
                tooltip: 'Nachrichten',
                handler: function (event, target, owner, tool) {
                    const record = tool.getWidgetRecord();
                    if (record?.get('has_inbox_mail')) {
                        // ExtJS route tokens do not accept literal dots or other URI-safe punctuation.
                        const sender = encodeURIComponent(record.get('email'))
                            .replace(/[.!'()*~]/g, character => '%' + character.charCodeAt(0).toString(16).toUpperCase());
                        Ext.getApplication().redirectTo('ds/mail_inbox/from_address/' + sender + '');
                    }
                }
            }
        }, {
            xtype: 'widgetcolumn',
            text: 'Verlauf',
            width: 75,
            sortable: false,
            stopSelection: true,
            widget: {
                xtype: 'glyphtool',
                glyphPrefix: 'fa fa-',
                glyph: 'history',
                tooltip: 'Änderungsverlauf anzeigen',
                handler: function (event, target, owner, tool) {
                    const record = tool.getWidgetRecord();
                    if (record) {
                        tool.getWidgetColumn().up('grid').openHistory(record.get('email'));
                    }
                }
            }
        },
        ...[
            { mode: 'aktuell', label: 'PDF aktuell', tooltip: 'PDF mit den aktuellen Angaben herunterladen' },
            { mode: 'einreichung', label: 'PDF Einreichung', tooltip: 'PDF mit den Angaben bei der letzten Einreichung herunterladen' }
        ].map(pdf => ({
            xtype: 'widgetcolumn',
            text: pdf.label,
            width: 110,
            sortable: false,
            stopSelection: true,
            widget: {
                xtype: 'glyphtool',
                glyphPrefix: 'fa fa-',
                glyph: 'file-pdf',
                tooltip: pdf.tooltip,
                handler: function (event, target, owner, tool) {
                    const record = tool.getWidgetRecord();
                    if (record) {
                        const view = tool.getWidgetColumn().up('grid');
                        const params = new URLSearchParams({ email: record.get('email'), stand: pdf.mode });
                        view.downloadFile('pdf?' + params, 'application/pdf', view.editorTitle + '-' + pdf.mode + '.pdf', tool);
                    }
                }
            }
        }))
    ],

    beforeDestroy: function () {
        this.editorWindow?.destroy();
        this.callParent(arguments);
    },

    openHistory: async function (email) {
        const encode = Ext.String.htmlEncode;
        const renderValue = value => value == null ? '—' : value === '' ? '(leer)' :
            encode(String(value)).replace(/\r\n|\r|\n/g, '<br>');
        const dialog = Ext.create('Ext.window.Window', {
            title: 'Änderungsverlauf – ' + encode(email),
            modal: true,
            width: 1000,
            height: 580,
            maxWidth: Ext.Element.getViewportWidth(),
            maxHeight: Ext.Element.getViewportHeight(),
            layout: 'fit',
            items: [{
                xtype: 'grid',
                emptyText: 'Keine Änderungen vorhanden.',
                store: {
                    fields: ['at', 'by', 'initial', 'label', 'before', 'after']
                },
                columns: [
                    { text: 'Zeitpunkt', dataIndex: 'at', width: 200, renderer: (value, meta, record) => {
                        const stamp = encode(value.replace(/(\.\d*?[1-9])0+$|\.0+$/, '$1'));
                        return record.get('initial') ? stamp + '<br>Erster gespeicherter Stand' : stamp;
                    } },
                    { text: 'Bearbeitet von', dataIndex: 'by', flex: 1, renderer: renderValue },
                    { text: 'Feld', dataIndex: 'label', flex: 1, renderer: renderValue },
                    { text: 'Vorher', dataIndex: 'before', flex: 2, cellWrap: true, renderer: renderValue },
                    { text: 'Nachher', dataIndex: 'after', flex: 2, cellWrap: true, renderer: renderValue }
                ].map(column => ({ ...column, sortable: false }))
            }],
            buttons: [{ text: 'Schließen', handler: () => dialog.close() }]
        });
        dialog.mon(this, 'destroy', () => dialog.destroy());
        dialog.show();
        dialog.setLoading('Änderungsverlauf wird geladen …');
        try {
            const data = await this.request('history?' + new URLSearchParams({ email }));
            if (!dialog.destroyed && !dialog.destroying) {
                dialog.down('grid').getStore().loadData(data.events.flatMap(event => event.changes.map(change => ({
                    ...change, at: event.at, by: event.by, initial: event.initial
                }))));
            }
        } catch (error) {
            if (!dialog.destroyed && !dialog.destroying) {
                dialog.close();
                this.showError(error);
            }
        } finally {
            if (!dialog.destroyed && !dialog.destroying) {
                dialog.setLoading(false);
            }
        }
    },

    initComponent: function () {
        const view = this;
        const baseColumns = Ext.clone(view.columns);
        view.store = Ext.create('Ext.data.Store', {
            autoDestroy: true,
            fields: ['email', 'state', 'formValues', { name: 'has_inbox_mail', type: 'boolean' }],
            pageSize: 50,
            remoteFilter: true,
            listeners: {
                metachange: function (store, meta) {
                    if (view.listColumnsConfigured || !Array.isArray(meta.listColumns)) {
                        return;
                    }
                    view.listColumnsConfigured = true;
                    if (meta.listColumns.length) {
                        view.reconfigure(store, [...baseColumns, ...meta.listColumns.map(column => ({
                            text: Ext.String.htmlEncode(column.label),
                            dataIndex: column.dataIndex,
                            flex: 1,
                            sortable: false,
                            ...(column.filterType ? { filter: { type: column.filterType } } : {}),
                            renderer: (value, metadata, record, rowIndex, colIndex, store, gridView) => {
                                const id = record.get('formValues')?.[column.dataIndex];
                                const renderer = column.renderer && Ext.util.Format[column.renderer];
                                return id != null && id !== '' && typeof renderer === 'function'
                                    ? renderer(id, metadata, record, rowIndex, colIndex, store, gridView, true)
                                    : Ext.String.htmlEncode(String(id ?? ''));
                            }
                        }))]);
                    }
                }
            },
            proxy: {
                type: 'ajax',
                url: view.routePath + 'records',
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
            itemId: 'emailSearch',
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
        }, {
            xtype: 'button',
            text: 'Excel exportieren',
            handler: button => view.exportExcel(button)
        }];
        view.bbar = { xtype: 'pagingtoolbar', store: view.store, displayInfo: true };
        view.callParent(arguments);
        view.on('afterrender', function () { view.store.loadPage(1); }, view, { single: true });
        view.on('selectionchange', function (model, records) {
            view.down('#openApplication').setDisabled(records.length !== 1);
        });
        view.on('itemdblclick', function (grid, record, item, index, event) {
            if (!event.getTarget('.' + Ext.baseCSSPrefix + 'btn', item)) {
                view.openEditor(record.get('email'));
            }
        });
    },

    exportExcel: function (button) {
        const filters = this.store.getFilters().getRange();
        const params = new URLSearchParams({
            search: this.down('#emailSearch').getValue()
        });
        if (filters.length > 0) {
            const proxy = this.store.getProxy();
            params.set(proxy.getFilterParam(), proxy.encodeFilters(filters));
        }
        return this.downloadFile('export?' + params,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', this.title + '.xlsx', button);
    },

    downloadFile: async function (path, mime, filename, button) {
        button.setDisabled(true);
        try {
            const response = await fetch(this.routePath + path);
            if (!response.ok || response.headers.get('Content-Type')?.split(';')[0] !== mime) {
                throw this.requestError(response.status, Ext.decode(await response.text(), true));
            }
            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            try {
                link.click();
            } finally {
                setTimeout(() => URL.revokeObjectURL(url), 1000);
            }
        } catch (error) {
            if (!this.destroyed && !this.destroying) {
                this.showError(error);
            }
        } finally {
            if (!button.destroyed && !button.destroying) {
                button.setDisabled(false);
            }
        }
    },

    requestError: function (status, data) {
        return new Error(data?.msg || (status === 403 ? 'Keine Berechtigung für ' + this.title + '.' : 'Die Anfrage ist fehlgeschlagen.'));
    },

    request: async function (url, options) {
        const response = await fetch(this.routePath + url, options);
        const data = Ext.decode(await response.text(), true);
        if (!response.ok || !data?.success) {
            throw this.requestError(response.status, data);
        }
        return data;
    },

    showError: function (error) {
        Ext.Msg.alert(this.title, Ext.String.htmlEncode(error.message));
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

    actionButtons: function () {
        return [];
    },

    confirmAction: function (dialog, onConfirm) {
        const encode = Ext.String.htmlEncode;
        Ext.Msg.show({
            title: encode(dialog.title),
            message: encode(dialog.message),
            buttons: Ext.Msg.YESNO,
            buttonText: { yes: encode(dialog.confirm), no: encode(dialog.cancel) },
            icon: Ext.Msg.QUESTION,
            fn: function (answer) {
                if (answer === 'yes') {
                    onConfirm();
                }
            }
        });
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
        const submitAction = async function (path, values, loadingText, closeEditor = true) {
            if (window.destroyed || submitting) {
                return false;
            }
            submitting = true;
            window.setLoading(Ext.String.htmlEncode(loadingText));
            try {
                await view.request(path, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ email: email, version: data.version, ...values })
                });
                if (closeEditor && !window.destroyed) {
                    window.close();
                }
                if (closeEditor && !view.destroyed) {
                    view.store.reload();
                }
                return true;
            } catch (error) {
                view.showError(error);
                return false;
            } finally {
                submitting = false;
                if (!window.destroyed) {
                    window.setLoading(false);
                }
            }
        };
        const window = Ext.create('Ext.window.Window', {
            title: view.editorTitle + ': ' + Ext.String.htmlEncode(email),
            modal: true,
            ...editorSize(),
            layout: 'fit',
            items: [form],
            listeners: { destroy: function () { view.editorWindow = null; } },
            buttons: [
                ...view.actionButtons(data, email, submitAction),
                {
                    text: 'Speichern',
                    hidden: !data.canWrite || !data.fields.some(field => field.editable),
                    handler: function () {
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
                        submitAction('record', { changes: changes }, 'Speichern …');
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
