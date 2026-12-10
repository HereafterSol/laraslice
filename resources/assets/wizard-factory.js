/* Shared Alpine factory for Create & Manage panels (extracted from wizard-panel.blade.php). */
(function () {
    function lsWizardConfig() {
        return window.larasliceWizardConfig || {};
    }
    function lsWizardCsrf() {
        return lsWizardConfig().csrfToken
            || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || '';
    }
    function lsWizardRoute(key, fallback) {
        const routes = lsWizardConfig().routes || {};
        return routes[key] || fallback;
    }

    function buildWizardFactory(initialTabOverride) {
function __rawWizard() {
    return {
        mainTab: initialTabOverride || lsWizardConfig().initialTab || 'wizard',
        showAdvancedUi: false,
        step: 1,
        projectName: '',
        domain: '',
        namespace: lsWizardConfig().namespace || 'App\\Slices',
        description: '',
        author: '',
        uiFramework: 'blatui',
        database: 'mysql',
        includeAuth: true,
        includeDatabase: true,
        includeApi: true,
        includeWorkflow: true,
        includeFlutter: false,
        autoGenerateRbac: true,
        permissions: [],
        newPermInput: '',
        customFields: [],
        childTables: [],
        wizardTargetTable: 'root',
        activeSliceIdx: 0,
        multiSliceData: {},
        showAddChildModal: false,
        newChildName: '',
        newChildRelation: 'hasMany',
        auditLogs: [],
        auditSearch: '',
        auditActionFilter: 'all',
        auditCounts: {},
        isLoadingAuditLogs: false,
                expandedAuditLogId: null,
        presetCategory: 'enterprise',
        workflowConfig: null,
        workflowRoles: [],
        showAddStateModal: false,
        showAddRoleModal: false,
        newState: { label: '', slug: '', color: 'slate', icon: 'clock', sla_hours: '', terminal: false },
        newRole: { name: '', slug: '', description: '', permissions: [] },
        showPortModal: false,
        portPreset: 'erp',
        portSourcePath: '',
        portDomain: 'ERP',
        portMode: 'system-base',
        portImportData: true,
        portWithFiles: false,
        portInspecting: false,
        portExecuting: false,
        portError: '',
        portInspectionData: null,
        portPlanData: { journeys: [], sidebar_preview: [], summary: null, domain: '' },
        portPlanJsonText: '',
        portActiveTab: 'sidebar',
        portExecutionLogs: [],
        pageArchTab: 'index',
        selectedUiSlice: 'Projects',
        selectedUiPage: 'index',
        selectedUiSubTab: 'overview',
        uiSliceSearch: '',

        sliceSearchQuery: '',
        sliceDomainFilter: '',
        sliceDomains: [],
        slicePage: 1,
        slicePerPage: 100,
        sliceTotal: 0,
        sliceTotalInstalled: 0,
        sliceHasMore: false,
        sliceWindowLimit: 50,
        sliceImpact: null,
        sliceImpactLoading: false,
        collapsedDomains: {},
        deleteModal: {
            open: false,
            targetType: 'slice',
            targetName: '',
            mode: 'complete',
            isDeleting: false,
            errorMessage: ''
        },
        toastMessage: '',
        toastType: 'success',
        isActionRunning: false,
        actionStatusText: '',

        slicesList() {
            if (!this.projectName) return [];
            return this.projectName.split(',').map(s => s.trim()).filter(Boolean);
        },

        isMultiSlice() {
            return this.slicesList().length > 1;
        },

        activeSliceName() {
            const list = this.slicesList();
            if (list.length === 0) return this.projectName || 'item';
            if (this.activeSliceIdx >= list.length) this.activeSliceIdx = 0;
            return list[this.activeSliceIdx] || list[0];
        },

        saveActiveSliceData() {
            const curName = this.activeSliceName();
            if (!this.multiSliceData[curName]) {
                this.multiSliceData[curName] = {};
            }
            this.multiSliceData[curName].fields = JSON.parse(JSON.stringify(this.customFields));
            this.multiSliceData[curName].childTables = JSON.parse(JSON.stringify(this.childTables));
        },

        switchSliceTab(idx) {
            this.saveActiveSliceData();
            this.activeSliceIdx = idx;
            const nextName = this.activeSliceName();
            if (this.multiSliceData[nextName]) {
                this.customFields = JSON.parse(JSON.stringify(this.multiSliceData[nextName].fields || []));
                this.childTables = JSON.parse(JSON.stringify(this.multiSliceData[nextName].childTables || []));
            } else {
                this.customFields = [
                    { name: 'name', label: 'Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '255', default: '' }
                ];
                this.childTables = [];
                this.multiSliceData[nextName] = {
                    fields: JSON.parse(JSON.stringify(this.customFields)),
                    childTables: []
                };
            }
            this.wizardTargetTable = 'root';
        },

        getSliceFieldsCount(sName) {
            if (sName === this.activeSliceName()) {
                return this.customFields.length;
            }
            return this.multiSliceData[sName]?.fields?.length ?? 1;
        },

        addMoreSlice() {
            const name = prompt('Enter new Slice Name (e.g. Customers, Invoices):');
            if (name) this.addNamedSlice(name);
        },

        addNamedSlice(name) {
            if (!name || !name.trim()) return;
            const clean = name.trim().replace(/,/g, '');
            if (!clean) return;
            this.saveActiveSliceData();
            if (this.projectName && this.projectName.trim()) {
                const currentList = this.slicesList();
                if (!currentList.includes(clean)) {
                    this.projectName = this.projectName.trim() + ', ' + clean;
                }
            } else {
                this.projectName = clean;
            }
            this.refreshRbacList();
            const list = this.slicesList();
            const newIdx = list.indexOf(clean);
            this.switchSliceTab(newIdx >= 0 ? newIdx : list.length - 1);
        },

        removeSlice(idx) {
            const list = this.slicesList();
            if (list.length <= 1) return;
            const toRemove = list[idx];
            if (!confirm(`Are you sure you want to remove slice "${toRemove}"?`)) return;
            list.splice(idx, 1);
            this.projectName = list.join(', ');
            delete this.multiSliceData[toRemove];
            this.refreshRbacList();
            this.activeSliceIdx = Math.max(0, idx - 1);
            this.switchSliceTab(this.activeSliceIdx);
        },

        pruneAuditLogsNow() {
            if (!confirm(`Are you sure you want to permanently prune audit logs older than ${this.pruneDaysOption} days?`)) return;
            this.isPruningAuditLogs = true;
            fetch('/laraslice/wizard/audit-logs/prune', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                body: JSON.stringify({
                    days: this.pruneDaysOption,
                    slice: this.selectedSlice?.name || 'all'
                })
            })
            .then(r => r.json())
            .then(d => {
                this.isPruningAuditLogs = false;
                this.showAuditPruneModal = false;
                alert(d.message || 'Audit logs pruned successfully.');
                this.loadAuditLogs(this.selectedSlice?.name);
            })
            .catch(e => {
                this.isPruningAuditLogs = false;
                alert('Pruning failed: ' + e.message);
            });
        },

        loadAuditLogs(sliceName) {
            if (!sliceName) return;
            this.isLoadingAuditLogs = true;
            const params = new URLSearchParams({ slice: sliceName, action: this.auditActionFilter, search: this.auditSearch || '' });
            fetch('/laraslice/wizard/audit-logs?' + params.toString(), {
                headers: { 'Accept': 'application/json' }
            })
            .then(r => r.json())
            .then(d => {
                this.isLoadingAuditLogs = false;
                if (d.success) {
                    this.auditLogs = d.logs || [];
                    this.auditCounts = d.counts || {};
                }
            })
            .catch(e => {
                this.isLoadingAuditLogs = false;
                console.error('Audit logs error:', e);
            });
        },

                        applyPreset(preset) {
            if (preset === 'legal_dispute_adjudication') {
                this.presetCategory = 'enterprise';
                this.includeWorkflow = true;
                this.projectName = 'Complaints, Hearings, Notices, Orders, FieldInquiries, MasterData';
                this.domain = 'Adjudication';
                this.description = 'Federal Ombudsman statutory dispute adjudication suite (Workplace Harassment & Women Property Rights) encompassing petition intake, multi-party respondents, summons dispatch, court cause lists, field inquiries, and dual-track speaking orders.';
                
                this.multiSliceData = {
                    'Complaints': {
                        fields: [
                            { name: 'complaint_no', label: 'Diary / Complaint #', type: 'string', width: '50%', required: true, nullable: false, optionsText: '100', default: '' },
                            { name: 'title', label: 'Complaint Title', type: 'string', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                            { name: 'complaint_type', label: 'Statutory Act / Type', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'harassment_workplace,property_rights_women', default: 'harassment_workplace' },
                            { name: 'complaint_subtype', label: 'Specific Sub-Type', type: 'select', width: '50%', required: false, nullable: true, optionsText: 'workplace_harassment,govt_office,private_sector,property_ownership,possession_deprivation', default: 'workplace_harassment' },
                            { name: 'region', label: 'Regional Ombudsman Office', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'head_office_islamabad,lahore,karachi,peshawar,quetta', default: 'head_office_islamabad' },
                            { name: 'filing_date', label: 'Date of Lodging', type: 'date', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'is_short_order', label: 'Order Track', type: 'select', width: '50%', required: false, nullable: true, optionsText: 'short_order,detailed_order', default: 'detailed_order' },
                            { name: 'status', label: 'Judicial Stage', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'lodged,deficient,maintainability_verified,preliminary_hearing,notice_issued,regular_hearing,evidence_recording,report_sought,orders_reserved,final_judgment,disposed_off', default: 'lodged' }
                        ],
                        childTables: [
                            {
                                name: 'accused',
                                label: 'Accused / Respondent Parties',
                                relation: 'hasMany',
                                fields: [
                                    { name: 'name', label: 'Respondent Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                                    { name: 'cnic', label: 'CNIC / National ID', type: 'string', width: '50%', required: false, nullable: true, optionsText: '20', default: '' },
                                    { name: 'designation', label: 'Designation / Post', type: 'string', width: '50%', required: false, nullable: true, optionsText: '100', default: '' },
                                    { name: 'address', label: 'Service Address for Summons', type: 'text', width: '100%', required: false, nullable: true, optionsText: '', default: '' }
                                ]
                            },
                            {
                                name: 'complaint_properties',
                                label: 'Disputed Properties & Assets',
                                relation: 'hasMany',
                                fields: [
                                    { name: 'property_nature', label: 'Property Nature', type: 'string', width: '50%', required: true, nullable: false, optionsText: 'residential,commercial,agricultural', default: 'residential' },
                                    { name: 'acquisition_mode', label: 'Mode of Acquisition', type: 'string', width: '50%', required: false, nullable: true, optionsText: 'inheritance,gift,purchase', default: 'inheritance' },
                                    { name: 'khasra_survey_no', label: 'Khasra / Survey #', type: 'string', width: '50%', required: false, nullable: true, optionsText: '100', default: '' },
                                    { name: 'location_address', label: 'Complete Property Location', type: 'text', width: '100%', required: false, nullable: true, optionsText: '', default: '' }
                                ]
                            },
                            {
                                name: 'harassment_attributes',
                                label: 'Harassment EAV Attributes',
                                relation: 'hasOne',
                                fields: [
                                    { name: 'harassment_nature', label: 'Harassment Nature', type: 'string', width: '50%', required: true, nullable: false, optionsText: 'physical,verbal,psychological,quid_pro_quo', default: 'verbal' },
                                    { name: 'is_cross_organization', label: 'Cross-Organization Matter', type: 'boolean', width: '50%', required: false, nullable: true, optionsText: '', default: '0' },
                                    { name: 'incident_date', label: 'Date of Incident', type: 'date', width: '50%', required: false, nullable: true, optionsText: '', default: '' }
                                ]
                            }
                        ]
                    },
                    'Hearings': {
                        fields: [
                            { name: 'complaint_id', label: 'Complaint / Case #', type: 'integer', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'hearing_date', label: 'Hearing Date', type: 'date', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'hearing_time', label: 'Session Time', type: 'string', width: '50%', required: false, nullable: true, optionsText: '50', default: '10:00 AM' },
                            { name: 'hearing_type', label: 'Hearing Type', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'preliminary,regular,evidence_of_parties,cross_examination,final_arguments', default: 'preliminary' },
                            { name: 'presiding_bench', label: 'Presiding Officer / Bench', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: 'Federal Ombudsperson Bench I' },
                            { name: 'attendance_record', label: 'Parties Attendance Summary', type: 'string', width: '50%', required: false, nullable: true, optionsText: '255', default: 'Complainant Present, Respondent Absent' },
                            { name: 'daily_order_sheet', label: 'Daily Interim Order Sheet', type: 'text', width: '100%', required: false, nullable: true, optionsText: '', default: '' }
                        ],
                        childTables: [
                            {
                                name: 'hearing_attendees',
                                label: 'Hearing Appearance Roster',
                                relation: 'hasMany',
                                fields: [
                                    { name: 'party_type', label: 'Party Type', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'complainant,respondent,counsel,witness', default: 'complainant' },
                                    { name: 'name', label: 'Attendee Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                                    { name: 'is_present', label: 'Present in Court', type: 'boolean', width: '50%', required: true, nullable: false, optionsText: '', default: '1' }
                                ]
                            }
                        ]
                    },
                    'Notices': {
                        fields: [
                            { name: 'complaint_id', label: 'Complaint Ref #', type: 'integer', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'diary_no', label: 'Summons / Notice Diary #', type: 'string', width: '50%', required: true, nullable: false, optionsText: '100', default: '' },
                            { name: 'notice_title', label: 'Summons Title / Purpose', type: 'string', width: '50%', required: true, nullable: false, optionsText: '200', default: 'Summons for Appearance & Written Reply' },
                            { name: 'recipient_party', label: 'Recipient (Accused / Org)', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                            { name: 'hearing_date', label: 'Appearance Hearing Date', type: 'date', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'dispatch_date', label: 'Dispatch Date', type: 'date', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'delivery_status', label: 'Service / Delivery Status', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'pending_dispatch,dispatched_tcs,served_verified,unserved_returned', default: 'dispatched_tcs' },
                            { name: 'tcs_consignment_no', label: 'Courier Tracking #', type: 'string', width: '50%', required: false, nullable: true, optionsText: '50', default: '' },
                            { name: 'notice_content', label: 'Formal Notice Legal Body', type: 'text', width: '100%', required: true, nullable: false, optionsText: '', default: '' }
                        ],
                        childTables: [
                            {
                                name: 'notice_templates',
                                label: 'Statutory Notice Letter Templates',
                                relation: 'hasMany',
                                fields: [
                                    { name: 'title', label: 'Template Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                                    { name: 'matter_type', label: 'Applicable Matter', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'harassment,property', default: 'harassment' },
                                    { name: 'template_body_html', label: 'HTML Letter Template', type: 'text', width: '100%', required: true, nullable: false, optionsText: '', default: '' }
                                ]
                            }
                        ]
                    },
                    'Orders': {
                        fields: [
                            { name: 'complaint_id', label: 'Complaint Ref #', type: 'integer', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'order_type', label: 'Order Track', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'short_order,detailed_order', default: 'detailed_order' },
                            { name: 'decision_type', label: 'Judicial Decision Verdict', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'ex_parte,allowed,dismissed_maintainability,penalty_imposed,restoration_decreed', default: 'penalty_imposed' },
                            { name: 'summary_findings', label: 'Adjudication Findings Summary', type: 'text', width: '100%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'law_officer_vetted', label: 'Vetted by Law Officer', type: 'boolean', width: '50%', required: false, nullable: true, optionsText: '', default: '1' },
                            { name: 'ombudsperson_signed', label: 'Signed by Federal Ombudsperson', type: 'boolean', width: '50%', required: true, nullable: false, optionsText: '', default: '0' },
                            { name: 'signed_at', label: 'Date of Execution', type: 'datetime', width: '50%', required: false, nullable: true, optionsText: '', default: '' }
                        ],
                        childTables: [
                            {
                                name: 'harassment_penalties',
                                label: 'Statutory Penalties Imposed',
                                relation: 'hasMany',
                                fields: [
                                    { name: 'penalty_type', label: 'Penalty Category', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'minor_censure,withholding_promotion,fine_compensation,dismissal_from_service', default: 'fine_compensation' },
                                    { name: 'compensation_amount', label: 'Fine / Quantum Compensation', type: 'decimal', width: '50%', required: false, nullable: true, optionsText: '12,2', default: '50000.00' },
                                    { name: 'enforcement_authority', label: 'Executing Organization / Officer', type: 'string', width: '50%', required: false, nullable: true, optionsText: '150', default: '' }
                                ]
                            }
                        ]
                    },
                    'FieldInquiries': {
                        fields: [
                            { name: 'complaint_id', label: 'Complaint Ref #', type: 'integer', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'authority_type', label: 'Inquiry Agency / Authority', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'deputy_commissioner,district_police_officer,workplace_inquiry_committee,revenue_tehsildar', default: 'deputy_commissioner' },
                            { name: 'authority_name', label: 'Officer / Agency Designation', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: 'Deputy Commissioner Islamabad' },
                            { name: 'request_date', label: 'Requisition Date', type: 'date', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'due_date', label: 'Compliance Due Date', type: 'date', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'report_status', label: 'Report Status', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'awaiting_submission,submitted_received,reminder_issued', default: 'awaiting_submission' },
                            { name: 'findings_summary', label: 'Executive Findings of Field Report', type: 'text', width: '100%', required: false, nullable: true, optionsText: '', default: '' }
                        ],
                        childTables: []
                    },
                    'MasterData': {
                        fields: [
                            { name: 'catalog_type', label: 'Taxonomy Catalog', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'complaint_types,subtypes,statuses,employment_natures,organization_types,regions', default: 'statuses' },
                            { name: 'code', label: 'Code / Slug', type: 'string', width: '50%', required: true, nullable: false, optionsText: '50', default: '' },
                            { name: 'name', label: 'Display Name / Title', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                            { name: 'is_active', label: 'Active', type: 'boolean', width: '50%', required: true, nullable: false, optionsText: '', default: '1' }
                        ],
                        childTables: [
                            {
                                name: 'statutory_subtypes',
                                label: 'Matter Sub-Types & Categories',
                                relation: 'hasMany',
                                fields: [
                                    { name: 'parent_type', label: 'Parent Matter Type', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'harassment,property', default: 'harassment' },
                                    { name: 'subtype_name', label: 'Subtype Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                                    { name: 'statutory_act', label: 'Governing Statutory Act', type: 'string', width: '50%', required: true, nullable: false, optionsText: '200', default: 'Act IV of 2010' }
                                ]
                            }
                        ]
                    }
                };

                this.customFields = JSON.parse(JSON.stringify(this.multiSliceData['Complaints'].fields));
                this.childTables = JSON.parse(JSON.stringify(this.multiSliceData['Complaints'].childTables));
                this.activeSliceIdx = 0;

                this.workflowConfig = {
                    enabled: true,
                    slug: 'adjudication_pipeline',
                    name: 'Ombudsman Judicial Adjudication Pipeline',
                    states: [
                        { slug: 'lodged', label: 'Fresh Complaint / Lodged', color: 'slate', icon: 'inbox', initial: true, sla_hours: 0 },
                        { slug: 'deficient', label: 'Deficient Notice Issued', color: 'rose', icon: 'alert-triangle', sla_hours: 0 },
                        { slug: 'maintainability_verified', label: 'Maintainability Scrutinized', color: 'indigo', icon: 'check-square', sla_hours: 0 },
                        { slug: 'preliminary_hearing', label: 'Preliminary Hearing Fixed', color: 'amber', icon: 'calendar', sla_hours: 0 },
                        { slug: 'notice_issued', label: 'Summons / Notice Issued', color: 'sky', icon: 'send', sla_hours: 0 },
                        { slug: 'regular_hearing', label: 'Regular Hearing in Progress', color: 'purple', icon: 'scale', sla_hours: 0 },
                        { slug: 'evidence_recording', label: 'Evidence of Parties / Cross-Exam', color: 'blue', icon: 'file-text', sla_hours: 0 },
                        { slug: 'report_sought', label: 'Field Inquiry Report Sought', color: 'cyan', icon: 'search', sla_hours: 0 },
                        { slug: 'orders_reserved', label: 'Arguments Concluded / Orders Reserved', color: 'orange', icon: 'clock', sla_hours: 0 },
                        { slug: 'final_judgment', label: 'Final Speaking Order Pronounced', color: 'emerald', icon: 'award', terminal: true },
                        { slug: 'disposed_off', label: 'Disposed Off / Inadmissible', color: 'zinc', icon: 'x-circle', terminal: true }
                    ],
                    transitions: [
                        { slug: 'scrutinize_deficiency', name: 'Mark Deficient & Notify Complainant', from: ['lodged'], to: 'deficient', permission: 'complaint.scrutiny', color: 'danger', requires_remarks: true, target_role: 'assistant_registrar' },
                        { slug: 'rectify_deficiency', name: 'Rectified - Re-submit for Scrutiny', from: ['deficient'], to: 'lodged', permission: 'complaint.lodge', color: 'secondary', requires_remarks: true, target_role: 'assistant_registrar' },
                        { slug: 'admit_preliminary', name: 'Formulate Maintainability Opinion -> Registrar', from: ['lodged'], to: 'maintainability_verified', permission: 'complaint.scrutiny', color: 'primary', requires_remarks: true, target_role: 'registrar' },
                        { slug: 'refer_to_ombudsperson', name: 'Forward Admissibility -> Ombudsperson', from: ['maintainability_verified'], to: 'maintainability_verified', permission: 'complaint.admissibility', color: 'indigo', requires_remarks: true, target_role: 'ombudsperson' },
                        { slug: 'dismiss_maintainability', name: 'Dismiss as Non-Maintainable', from: ['maintainability_verified'], to: 'disposed_off', permission: 'complaint.judicial_rule', color: 'danger', requires_remarks: true, target_role: 'ombudsperson' },
                        { slug: 'fix_hearing_cause_list', name: 'Fix for Hearing & Issue Summons', from: ['maintainability_verified'], to: 'notice_issued', permission: 'complaint.fix_hearing', color: 'sky', requires_remarks: true, target_role: 'registrar' },
                        { slug: 'commence_regular_hearing', name: 'Notices Served -> Forward File to Legal Advisor', from: ['notice_issued'], to: 'regular_hearing', permission: 'complaint.hear', color: 'purple', requires_remarks: true, target_role: 'legal_advisor' },
                        { slug: 'seek_inquiry_report', name: 'Seek Field Report (DC/Police/Org)', from: ['regular_hearing'], to: 'report_sought', permission: 'complaint.hear', color: 'cyan', requires_remarks: true, target_role: 'legal_advisor' },
                        { slug: 'record_evidence', name: 'Record Evidence & Cross Examination', from: ['regular_hearing', 'report_sought'], to: 'evidence_recording', permission: 'complaint.hear', color: 'blue', requires_remarks: true, target_role: 'legal_advisor' },
                        { slug: 'reserve_orders', name: 'Conclude Arguments & Draft Order', from: ['evidence_recording', 'regular_hearing'], to: 'orders_reserved', permission: 'complaint.draft_order', color: 'amber', requires_remarks: true, target_role: 'legal_advisor' },
                        { slug: 'law_officer_scrutiny', name: 'Forward Detailed Order -> Law Officer Scrutiny', from: ['orders_reserved'], to: 'orders_reserved', permission: 'complaint.draft_order', color: 'indigo', requires_remarks: true, target_role: 'law_officer' },
                        { slug: 'submit_to_ombudsperson', name: 'Submit Vetted Order -> Ombudsperson for Signature', from: ['orders_reserved'], to: 'orders_reserved', permission: 'complaint.vet_order', color: 'purple', requires_remarks: true, target_role: 'ombudsperson' },
                        { slug: 'pronounce_speaking_order', name: 'Sign & Pronounce Final Order', from: ['orders_reserved'], to: 'final_judgment', permission: 'complaint.judicial_rule', color: 'success', requires_remarks: true, requires_attachment: true, target_role: 'registrar' }
                    ]
                };
                this.workflowRoles = [
                    { slug: 'assistant_registrar', name: 'Assistant Registrar', description: 'Scrutinizes petitions for legal maintainability and prepares case index/brief', seed: true, seedUser: true, permissions: ['complaint.view', 'complaint.scrutiny'] },
                    { slug: 'registrar', name: 'Registrar', description: 'Verifies admissibility, manages cause lists, issues summons, and maintains judicial records', seed: true, seedUser: true, permissions: ['complaint.view', 'complaint.admissibility', 'complaint.fix_hearing'] },
                    { slug: 'legal_advisor', name: 'Legal Advisor', description: 'Conducts formal hearings, examines evidence/witnesses, and drafts short & detailed orders', seed: true, seedUser: true, permissions: ['complaint.view', 'complaint.hear', 'complaint.draft_order'] },
                    { slug: 'law_officer', name: 'Law Officer', description: 'Vets statutory drafting, legal grounds, and legal precedents of detailed orders', seed: true, seedUser: true, permissions: ['complaint.view', 'complaint.vet_order'] },
                    { slug: 'ombudsperson', name: 'Ombudsperson', description: 'Federal Ombudsperson: judicial rulings on maintainability and signing speaking judgments', seed: true, seedUser: true, permissions: ['complaint.view', 'complaint.judicial_rule'] }
                ];
                this.refreshRbacList();
                this.wizardTargetTable = 'root';
            } else if (preset === 'grant_subsidy_pipeline') {
                this.presetCategory = 'enterprise';
                this.includeWorkflow = true;
                this.projectName = 'GrantApplications';
                this.domain = 'Grants & Subsidies';
                this.description = 'Social welfare grant disbursement pipeline with eligibility scrutiny, committee sanction, pre-audit, and bank disbursement.';
                this.customFields = [
                    { name: 'application_number', label: 'Application #', type: 'string', width: '50%', required: true, nullable: false, optionsText: '100', default: '' },
                    { name: 'applicant_name', label: 'Applicant Full Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                    { name: 'identification_number', label: 'National ID / Passport', type: 'string', width: '50%', required: true, nullable: false, optionsText: '50', default: '' },
                    { name: 'grant_type', label: 'Grant Category', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'education_stipend,marriage_grant,medical_aid,welfare_assistance', default: 'education_stipend' },
                    { name: 'requested_amount', label: 'Requested Grant ($)', type: 'decimal', width: '50%', required: true, nullable: false, optionsText: '14,2', default: '0.00' },
                    { name: 'approved_amount', label: 'Sanctioned Amount ($)', type: 'decimal', width: '50%', required: false, nullable: true, optionsText: '14,2', default: '0.00' },
                    { name: 'disbursement_bank', label: 'Banking Channel', type: 'string', width: '50%', required: false, nullable: true, optionsText: '100', default: '' },
                    { name: 'status', label: 'Pipeline State', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'submitted,eligibility_verified,committee_sanctioned,pre_audit_cleared,fund_disbursed,rejected', default: 'submitted' }
                ];
                this.childTables = [
                    {
                        name: 'disbursement_ledgers',
                        label: 'Disbursement Ledger',
                        relation: 'hasMany',
                        fields: [
                            { name: 'transaction_ref', label: 'Bank Ref #', type: 'string', width: '50%', required: true, nullable: false, optionsText: '100', default: '' },
                            { name: 'amount_released', label: 'Amount Released ($)', type: 'decimal', width: '50%', required: true, nullable: false, optionsText: '14,2', default: '0.00' },
                            { name: 'cleared_date', label: 'Settlement Date', type: 'date', width: '50%', required: false, nullable: true, optionsText: '', default: '' }
                        ]
                    }
                ];
                this.workflowConfig = {
                    enabled: true,
                    slug: 'grant_applications',
                    name: 'Social Grant & Capital Disbursement Pipeline',
                    states: [
                        { slug: 'submitted', label: 'Submitted / Desk Intake', color: 'slate', icon: 'file-text', initial: true, sla_hours: 24 },
                        { slug: 'eligibility_verified', label: 'Eligibility Verified', color: 'sky', icon: 'check-square', sla_hours: 48 },
                        { slug: 'committee_sanctioned', label: 'Committee Sanction Approved', color: 'purple', icon: 'users', sla_hours: 72 },
                        { slug: 'pre_audit_cleared', label: 'Pre-Audit Passed', color: 'amber', icon: 'shield-check', sla_hours: 48 },
                        { slug: 'fund_disbursed', label: 'Bank Fund Disbursed', color: 'emerald', icon: 'credit-card', terminal: true },
                        { slug: 'rejected', label: 'Application Rejected', color: 'rose', icon: 'x-circle', terminal: true }
                    ],
                    transitions: [
                        { slug: 'verify_eligibility', name: 'Verify Applicant Eligibility', from: ['submitted'], to: 'eligibility_verified', permission: 'grant.scrutiny', color: 'primary', requires_remarks: true, target_role: 'eligibility_scrutineer' },
                        { slug: 'reject_intake', name: 'Reject for Non-Compliance', from: ['submitted'], to: 'rejected', permission: 'grant.scrutiny', color: 'danger', requires_remarks: true },
                        { slug: 'submit_committee_batch', name: 'Submit to Grants Committee', from: ['eligibility_verified'], to: 'committee_sanctioned', permission: 'grant.committee', color: 'purple', requires_remarks: true, target_role: 'committee_secretary' },
                        { slug: 'clear_pre_audit', name: 'Pre-Audit Regulatory Clearance', from: ['committee_sanctioned'], to: 'pre_audit_cleared', permission: 'grant.audit', color: 'amber', requires_remarks: true, target_role: 'audit_controller' },
                        { slug: 'release_disbursement', name: 'Authorize Bank Release & Disburse', from: ['pre_audit_cleared'], to: 'fund_disbursed', permission: 'grant.disburse', color: 'success', requires_remarks: true, requires_attachment: true, target_role: 'disbursement_treasurer' }
                    ]
                };
                this.workflowRoles = [
                    { slug: 'intake_officer', name: 'Intake Verification Officer', description: 'Verifies applicant identity and completeness of documentation', seed: true, seedUser: true, permissions: ['grant.view', 'grant.intake'] },
                    { slug: 'eligibility_scrutineer', name: 'Eligibility Scrutiny Officer', description: 'Calculates quota eligibility and applies statutory formula', seed: true, seedUser: true, permissions: ['grant.view', 'grant.scrutiny'] },
                    { slug: 'committee_secretary', name: 'Grants Committee Secretary', description: 'Records committee consensus and sanctions grant batches', seed: true, seedUser: true, permissions: ['grant.view', 'grant.committee'] },
                    { slug: 'audit_controller', name: 'Pre-Audit Controller', description: 'Ensures statutory compliance and voucher authorization', seed: true, seedUser: true, permissions: ['grant.view', 'grant.audit'] },
                    { slug: 'disbursement_treasurer', name: 'Disbursement Treasurer', description: 'Transmits payment instructions and reconciles banking records', seed: true, seedUser: true, permissions: ['grant.view', 'grant.disburse'] }
                ];
                this.wizardTargetTable = 'root';
            } else if (preset === 'executive_procurement_approval') {
                this.presetCategory = 'enterprise';
                this.includeWorkflow = true;
                this.projectName = 'Requisitions';
                this.domain = 'Procurement & Operations';
                this.description = 'Executive capital expenditure requisition pipeline with budget verification, committee endorsement, and PO generation.';
                this.customFields = [
                    { name: 'requisition_number', label: 'Requisition Ref #', type: 'string', width: '50%', required: true, nullable: false, optionsText: '100', default: '' },
                    { name: 'title', label: 'Requisition Title', type: 'string', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                    { name: 'department_name', label: 'Requesting Department', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                    { name: 'estimated_cost', label: 'Estimated Expenditure ($)', type: 'decimal', width: '50%', required: true, nullable: false, optionsText: '14,2', default: '0.00' },
                    { name: 'budget_code', label: 'GL / Budget Code', type: 'string', width: '50%', required: false, nullable: true, optionsText: '50', default: '' },
                    { name: 'justification', label: 'Business Justification', type: 'text', width: '100%', required: false, nullable: true, optionsText: '', default: '' },
                    { name: 'status', label: 'Authorization Stage', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'draft,department_endorsed,budget_scrutinized,board_sanctioned,po_generated,returned_observation', default: 'draft' }
                ];
                this.childTables = [
                    {
                        name: 'requisition_items',
                        label: 'Requisition Line Items',
                        relation: 'hasMany',
                        fields: [
                            { name: 'item_name', label: 'Item Description', type: 'string', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                            { name: 'quantity', label: 'Quantity', type: 'integer', width: '25%', required: true, nullable: false, optionsText: '', default: '1' },
                            { name: 'unit_price', label: 'Unit Price ($)', type: 'decimal', width: '25%', required: true, nullable: false, optionsText: '10,2', default: '0.00' }
                        ]
                    }
                ];
                this.workflowConfig = {
                    enabled: true,
                    slug: 'requisitions',
                    name: 'Executive Requisition & Capital Expenditure Approval',
                    states: [
                        { slug: 'draft', label: 'Draft / Requisitioned', color: 'slate', icon: 'file-text', initial: true, sla_hours: 24 },
                        { slug: 'department_endorsed', label: 'Department Endorsed', color: 'sky', icon: 'user-check', sla_hours: 48 },
                        { slug: 'budget_scrutinized', label: 'Budget Scrutinized', color: 'amber', icon: 'calculator', sla_hours: 48 },
                        { slug: 'board_sanctioned', label: 'Executive Board Sanctioned', color: 'purple', icon: 'shield-check', sla_hours: 72 },
                        { slug: 'po_generated', label: 'Purchase Order Issued', color: 'emerald', icon: 'shopping-cart', terminal: true },
                        { slug: 'returned_observation', label: 'Returned with Observation', color: 'rose', icon: 'alert-triangle', terminal: false }
                    ],
                    transitions: [
                        { slug: 'endorse_department', name: 'Endorse Departmental Requisition', from: ['draft', 'returned_observation'], to: 'department_endorsed', permission: 'procurement.endorse', color: 'primary', requires_remarks: true, target_role: 'department_director' },
                        { slug: 'scrutinize_budget', name: 'Verify Budget & Allocation Codes', from: ['department_endorsed'], to: 'budget_scrutinized', permission: 'procurement.scrutiny', color: 'amber', requires_remarks: true, target_role: 'budget_scrutineer' },
                        { slug: 'return_with_observation', name: 'Mark Back with Budget Observation', from: ['department_endorsed', 'budget_scrutinized'], to: 'returned_observation', permission: 'procurement.scrutiny', color: 'danger', requires_remarks: true, target_role: 'requisition_author' },
                        { slug: 'board_sanction', name: 'Grant Executive Board Approval', from: ['budget_scrutinized'], to: 'board_sanctioned', permission: 'procurement.sanction', color: 'purple', requires_remarks: true, requires_attachment: true, target_role: 'executive_board' },
                        { slug: 'issue_purchase_order', name: 'Generate & Dispatch Purchase Order', from: ['board_sanctioned'], to: 'po_generated', permission: 'procurement.issue', color: 'success', requires_remarks: true }
                    ]
                };
                this.workflowRoles = [
                    { slug: 'requisition_author', name: 'Requisition Author', description: 'Drafts procurement requests and responds to observations', seed: true, seedUser: true, permissions: ['procurement.view', 'procurement.create'] },
                    { slug: 'department_director', name: 'Department Director', description: 'Endorses departmental requisitions before financial submission', seed: true, seedUser: true, permissions: ['procurement.view', 'procurement.endorse'] },
                    { slug: 'budget_scrutineer', name: 'Budget Scrutineer', description: 'Verifies ledger codes, availability of funds, and compliance', seed: true, seedUser: true, permissions: ['procurement.view', 'procurement.scrutiny'] },
                    { slug: 'executive_board', name: 'Executive Sanctioning Authority', description: 'Grants final corporate financial approval for capital purchases', seed: true, seedUser: true, permissions: ['procurement.view', 'procurement.sanction', 'procurement.issue'] }
                ];
                this.wizardTargetTable = 'root';
            } else if (preset === 'support_service_ticket') {
                this.presetCategory = 'enterprise';
                this.includeWorkflow = true;
                this.projectName = 'Tickets';
                this.domain = 'Customer Service';
                this.description = 'Multi-tier customer support ticket lifecycle with triage, engineering escalation, SLA timers, and resolution.';
                this.customFields = [
                    { name: 'ticket_number', label: 'Ticket #', type: 'string', width: '50%', required: true, nullable: false, optionsText: '100', default: '' },
                    { name: 'subject', label: 'Ticket Subject', type: 'string', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                    { name: 'priority', label: 'Priority Tier', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'low,medium,high,urgent', default: 'medium' },
                    { name: 'customer_email', label: 'Requester Email', type: 'email', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                    { name: 'category', label: 'Category', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'technical,billing,feature_request,incident', default: 'technical' },
                    { name: 'status', label: 'Lifecycle Stage', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'new,triaged,in_progress,escalated_engineering,resolved,closed', default: 'new' }
                ];
                this.childTables = [
                    {
                        name: 'ticket_replies',
                        label: 'Ticket Responses',
                        relation: 'hasMany',
                        fields: [
                            { name: 'reply_body', label: 'Reply Message', type: 'text', width: '100%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'author_name', label: 'Author Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                            { name: 'is_internal_note', label: 'Internal Staff Note', type: 'boolean', width: '50%', required: false, nullable: true, optionsText: '', default: '0' }
                        ]
                    }
                ];
                this.workflowConfig = {
                    enabled: true,
                    slug: 'tickets',
                    name: 'Enterprise Support Ticket & SLA Escalation',
                    states: [
                        { slug: 'new', label: 'New / Unassigned', color: 'slate', icon: 'inbox', initial: true, sla_hours: 2 },
                        { slug: 'triaged', label: 'Triaged & Assigned', color: 'sky', icon: 'user-check', sla_hours: 8 },
                        { slug: 'in_progress', label: 'Under Investigation', color: 'amber', icon: 'clock', sla_hours: 24 },
                        { slug: 'escalated_engineering', label: 'Escalated to Engineering', color: 'purple', icon: 'code', sla_hours: 48 },
                        { slug: 'resolved', label: 'Resolved / Solved', color: 'emerald', icon: 'check-circle', sla_hours: null },
                        { slug: 'closed', label: 'Closed & Archived', color: 'slate', icon: 'check-check', terminal: true, sla_hours: null }
                    ],
                    transitions: [
                        { slug: 'triage', name: 'Assign to Support Agent', from: ['new'], to: 'triaged', permission: 'tickets.triage', color: 'primary', requires_remarks: false, target_role: 'support_agent' },
                        { slug: 'escalate_engineering', name: 'Escalate to Engineering Team', from: ['triaged', 'in_progress'], to: 'escalated_engineering', permission: 'tickets.escalate', color: 'purple', requires_remarks: true, target_role: 'software_engineer' },
                        { slug: 'resolve', name: 'Mark Ticket Resolved', from: ['triaged', 'in_progress', 'escalated_engineering'], to: 'resolved', permission: 'tickets.resolve', color: 'success', requires_remarks: true, target_role: 'support_lead' },
                        { slug: 'close', name: 'Close & Archive Ticket', from: ['resolved'], to: 'closed', permission: 'tickets.close', color: 'secondary' },
                        { slug: 'reopen', name: 'Reopen Ticket', from: ['resolved', 'closed'], to: 'in_progress', permission: 'tickets.reopen', color: 'warning', requires_remarks: true, target_role: 'support_agent' }
                    ]
                };
                this.workflowRoles = [
                    { slug: 'support_agent', name: 'Customer Support Agent', description: 'Handles first-line support ticket response and triage', seed: true, seedUser: true, permissions: ['tickets.view', 'tickets.triage', 'tickets.edit'] },
                    { slug: 'support_lead', name: 'Support Team Lead', description: 'Supervises ticket queues and SLA escalations', seed: true, seedUser: true, permissions: ['tickets.view', 'tickets.resolve', 'tickets.edit'] },
                    { slug: 'software_engineer', name: 'Software Engineer', description: 'Resolves technical bugs and infrastructure issues', seed: true, seedUser: true, permissions: ['tickets.view', 'tickets.edit'] }
                ];
                this.wizardTargetTable = 'root';
            } else if (preset === 'asset_inventory') {
                this.presetCategory = 'crud';
                this.includeWorkflow = false;
                this.workflowConfig = null;
                this.workflowRoles = [];
                this.projectName = 'Assets';
                this.domain = 'Inventory';
                this.description = 'Corporate asset inventory, equipment allocation, and serial maintenance tracking';
                this.customFields = [
                    { name: 'asset_tag', label: 'Asset Barcode / Tag', type: 'string', width: '50%', required: true, nullable: false, optionsText: '100', default: '' },
                    { name: 'name', label: 'Equipment Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                    { name: 'category', label: 'Hardware Category', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'laptop,workstation,server,mobile,peripheral', default: 'laptop' },
                    { name: 'purchase_cost', label: 'Purchase Cost ($)', type: 'decimal', width: '50%', required: false, nullable: true, optionsText: '10,2', default: '0.00' },
                    { name: 'purchase_date', label: 'Purchase Date', type: 'date', width: '50%', required: false, nullable: true, optionsText: '', default: '' },
                    { name: 'serial_number', label: 'Serial Number', type: 'string', width: '50%', required: false, nullable: true, optionsText: '100', default: '' },
                    { name: 'status', label: 'Deployment State', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'in_stock,assigned,under_repair,retired', default: 'in_stock' }
                ];
                this.childTables = [
                    {
                        name: 'maintenance_logs',
                        label: 'Service Records',
                        relation: 'hasMany',
                        fields: [
                            { name: 'service_date', label: 'Service Date', type: 'date', width: '50%', required: true, nullable: false, optionsText: '', default: '' },
                            { name: 'technician_name', label: 'Technician', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                            { name: 'service_cost', label: 'Repair Cost ($)', type: 'decimal', width: '50%', required: false, nullable: true, optionsText: '10,2', default: '0.00' },
                            { name: 'notes', label: 'Diagnostic Notes', type: 'text', width: '100%', required: false, nullable: true, optionsText: '', default: '' }
                        ]
                    }
                ];
                this.wizardTargetTable = 'root';
            } else if (preset === 'crm_suite') {
                this.presetCategory = 'crud';
                this.includeWorkflow = false;
                this.workflowConfig = null;
                this.workflowRoles = [];
                this.projectName = 'Companies, Contacts, Deals';
                this.domain = 'CRM';
                this.description = 'Complete B2B CRM Suite with Account Companies, People Contacts, and Sales Pipeline Deals';
                this.multiSliceData = {
                    'Companies': {
                        fields: [
                            { name: 'name', label: 'Company Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                            { name: 'industry', label: 'Industry', type: 'string', width: '50%', required: false, nullable: true, optionsText: '100', default: '' },
                            { name: 'website', label: 'Website URL', type: 'string', width: '50%', required: false, nullable: true, optionsText: '255', default: '' },
                            { name: 'phone', label: 'Phone', type: 'string', width: '50%', required: false, nullable: true, optionsText: '50', default: '' },
                            { name: 'annual_revenue', label: 'Annual Revenue', type: 'decimal', width: '50%', required: false, nullable: true, optionsText: '14,2', default: '0.00' },
                            { name: 'status', label: 'Account Tier', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'prospect,customer,churned', default: 'prospect' }
                        ],
                        childTables: []
                    },
                    'Contacts': {
                        fields: [
                            { name: 'first_name', label: 'First Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '100', default: '' },
                            { name: 'last_name', label: 'Last Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '100', default: '' },
                            { name: 'email', label: 'Email', type: 'email', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                            { name: 'phone', label: 'Direct Phone', type: 'string', width: '50%', required: false, nullable: true, optionsText: '50', default: '' },
                            { name: 'job_title', label: 'Job Title', type: 'string', width: '50%', required: false, nullable: true, optionsText: '150', default: '' },
                            { name: 'company_id', label: 'Company ID', type: 'integer', width: '50%', required: false, nullable: true, optionsText: '', default: '' }
                        ],
                        childTables: []
                    },
                    'Deals': {
                        fields: [
                            { name: 'title', label: 'Deal Title', type: 'string', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                            { name: 'value', label: 'Deal Value ($)', type: 'decimal', width: '50%', required: true, nullable: false, optionsText: '14,2', default: '0.00' },
                            { name: 'stage', label: 'Pipeline Stage', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'lead,qualified,proposal,negotiation,won,lost', default: 'lead' },
                            { name: 'close_date', label: 'Expected Close Date', type: 'date', width: '50%', required: false, nullable: true, optionsText: '', default: '' },
                            { name: 'company_id', label: 'Company ID', type: 'integer', width: '50%', required: false, nullable: true, optionsText: '', default: '' }
                        ],
                        childTables: []
                    }
                };
                this.activeSliceIdx = 0;
                this.customFields = JSON.parse(JSON.stringify(this.multiSliceData['Companies'].fields));
                this.childTables = [];
                this.wizardTargetTable = 'root';
            } else if (preset === 'ecommerce_suite') {
                this.presetCategory = 'crud';
                this.includeWorkflow = false;
                this.workflowConfig = null;
                this.workflowRoles = [];
                this.projectName = 'Products, Orders, Customers';
                this.domain = 'Commerce';
                this.description = 'Full E-Commerce suite with catalog items, buyer checkouts, and customer profiles';
                this.multiSliceData = {
                    'Products': {
                        fields: [
                            { name: 'sku', label: 'SKU Code', type: 'string', width: '50%', required: true, nullable: false, optionsText: '100', default: '' },
                            { name: 'name', label: 'Product Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                            { name: 'price', label: 'Price ($)', type: 'decimal', width: '50%', required: true, nullable: false, optionsText: '10,2', default: '0.00' },
                            { name: 'stock_quantity', label: 'Stock Qty', type: 'integer', width: '50%', required: true, nullable: false, optionsText: '', default: '0' },
                            { name: 'status', label: 'Status', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'draft,active,archived', default: 'draft' }
                        ],
                        childTables: []
                    },
                    'Orders': {
                        fields: [
                            { name: 'order_number', label: 'Order #', type: 'string', width: '50%', required: true, nullable: false, optionsText: '50', default: '' },
                            { name: 'total_amount', label: 'Total ($)', type: 'decimal', width: '50%', required: true, nullable: false, optionsText: '14,2', default: '0.00' },
                            { name: 'status', label: 'Fulfillment Status', type: 'select', width: '50%', required: true, nullable: false, optionsText: 'pending,processing,shipped,delivered,cancelled', default: 'pending' }
                        ],
                        childTables: []
                    },
                    'Customers': {
                        fields: [
                            { name: 'full_name', label: 'Customer Name', type: 'string', width: '50%', required: true, nullable: false, optionsText: '150', default: '' },
                            { name: 'email', label: 'Email', type: 'email', width: '50%', required: true, nullable: false, optionsText: '255', default: '' },
                            { name: 'phone', label: 'Phone', type: 'string', width: '50%', required: false, nullable: true, optionsText: '50', default: '' }
                        ],
                        childTables: []
                    }
                };
                this.activeSliceIdx = 0;
                this.customFields = JSON.parse(JSON.stringify(this.multiSliceData['Products'].fields));
                this.childTables = [];
                this.wizardTargetTable = 'root';
            }
            this.refreshRbacList();
        },
        initDefaultWorkflow() {
            const slug = (this.projectName || 'item').toLowerCase().replace(/[^a-z0-9_]/g, '_');
            const studly = (this.projectName || 'Item').replace(/[^a-zA-Z0-9]/g, '');
            this.workflowConfig = {
                enabled: true,
                slug: slug,
                name: (this.projectName || 'Item') + ' Lifecycle Workflow',
                states: [
                    { slug: 'draft', label: 'Draft', color: 'slate', icon: 'file-text', initial: true, sla_hours: null },
                    { slug: 'under_review', label: 'Under Review', color: 'amber', icon: 'clock', initial: false, sla_hours: 24 },
                    { slug: 'approved', label: 'Approved', color: 'emerald', icon: 'check-circle', initial: false, sla_hours: null },
                    { slug: 'rejected', label: 'Rejected', color: 'rose', icon: 'x-circle', initial: false, terminal: true, sla_hours: null }
                ],
                transitions: [
                    { slug: 'submit', name: 'Submit for Review', from: ['draft'], to: 'under_review', permission: null, color: 'primary', requires_remarks: false, target_role: 'reviewer' },
                    { slug: 'approve', name: 'Approve Record', from: ['under_review'], to: 'approved', permission: `${slug}.edit`, color: 'success', requires_remarks: true, target_role: 'approver' },
                    { slug: 'reject', name: 'Reject back to Draft', from: ['under_review'], to: 'draft', permission: `${slug}.edit`, color: 'danger', requires_remarks: true, target_role: 'reviewer' }
                ]
            };
            this.workflowRoles = [
                { slug: `${slug}_reviewer`, name: `${studly} Reviewer`, description: `Reviews and triages ${this.projectName || 'item'} records`, seed: true, seedUser: true, permissions: [`${slug}.view`, `${slug}.edit`] },
                { slug: `${slug}_approver`, name: `${studly} Approver`, description: `Authorizes and signs off on ${this.projectName || 'item'} records`, seed: true, seedUser: true, permissions: [`${slug}.view`, `${slug}.edit`] }
            ];
        },

        toggleWorkflow(val) {
            this.includeWorkflow = val;
            if (val && (!this.workflowConfig || !this.workflowConfig.states || this.workflowConfig.states.length === 0)) {
                this.initDefaultWorkflow();
            }
        },

        addWorkflowState() {
            if (!this.newState.label.trim()) return;
            const sSlug = this.newState.slug.trim() || this.newState.label.toLowerCase().replace(/[^a-z0-9_]/g, '_');
            if (!this.workflowConfig) this.initDefaultWorkflow();
            this.workflowConfig.states.push({
                slug: sSlug,
                label: this.newState.label.trim(),
                color: this.newState.color || 'slate',
                icon: this.newState.icon || 'clock',
                sla_hours: this.newState.sla_hours ? parseInt(this.newState.sla_hours) : null,
                initial: false,
                terminal: !!this.newState.terminal
            });
            this.newState = { label: '', slug: '', color: 'slate', icon: 'clock', sla_hours: '', terminal: false };
            this.showAddStateModal = false;
        },

        removeWorkflowState(idx) {
            if (this.workflowConfig && this.workflowConfig.states) {
                this.workflowConfig.states.splice(idx, 1);
            }
        },

        addCustomRole() {
            if (!this.newRole.name.trim()) return;
            const rSlug = this.newRole.slug.trim() || this.newRole.name.toLowerCase().replace(/[^a-z0-9_]/g, '_');
            const basePerm = (this.projectName || 'item').toLowerCase().replace(/[^a-z0-9_]/g, '_');
            this.workflowRoles.push({
                slug: rSlug,
                name: this.newRole.name.trim(),
                description: this.newRole.description.trim() || `Operational role for ${this.newRole.name}`,
                seed: true,
                seedUser: true,
                permissions: [`${basePerm}.view`, `${basePerm}.edit`]
            });
            this.newRole = { name: '', slug: '', description: '', permissions: [] };
            this.showAddRoleModal = false;
        },

        removeWorkflowRole(idx) {
            this.workflowRoles.splice(idx, 1);
        },

        selectedRolesForGeneration() {
            if (!this.includeWorkflow) return [];
            return (this.workflowRoles || []).filter(r => r.seed !== false).map(r => ({
                slug: r.slug,
                name: r.name,
                description: r.description,
                seedUser: r.seedUser !== false,
                permissions: r.permissions || []
            }));
        },
        refreshRbacList() {
            if (!this.autoGenerateRbac) return;
            let defaults = [];
            if (this.isMultiSlice()) {
                this.slicesList().forEach(sName => {
                    const base = sName.toLowerCase().replace(/[^a-z0-9_]/g, '_').replace(/s$/, '');
                    defaults.push(`${base}.view`, `${base}.create`, `${base}.edit`, `${base}.delete`);
                });
            } else {
                const base = (this.projectName || 'item').toLowerCase().replace(/[^a-z0-9_]/g, '_').replace(/s$/, '');
                defaults = [
                    `${base}.view`,
                    `${base}.create`,
                    `${base}.edit`,
                    `${base}.delete`
                ];
            }
            // Keep any existing custom permissions not in old CRUD
            const custom = this.permissions.filter(p => !p.endsWith('.view') && !p.endsWith('.create') && !p.endsWith('.edit') && !p.endsWith('.delete'));
            this.permissions = [...defaults, ...custom];
        },

        addCustomRbac() {
            let val = (this.newPermInput || '').trim();
            if (!val) return;
            const base = (this.projectName || 'item').toLowerCase().replace(/[^a-z0-9_]/g, '_').replace(/s$/, '');
            if (!val.includes('.')) {
                val = `${base}.${val}`;
            }
            if (!this.permissions.includes(val)) {
                this.permissions.push(val);
            }
            this.newPermInput = '';
        },

        removeRbac(idx) {
            this.permissions.splice(idx, 1);
        },

        currentFieldsList() {
            if (this.wizardTargetTable === 'root' || this.wizardTargetTable === null || typeof this.childTables[this.wizardTargetTable] === 'undefined') {
                return this.customFields;
            }
            return this.childTables[this.wizardTargetTable].fields;
        },

        addWizardField() {
            this.currentFieldsList().push({
                name: '',
                label: '',
                type: 'string',
                width: '50%',
                required: false,
                nullable: true,
                optionsText: '',
                default: ''
            });
        },

        removeWizardField(index) {
            this.currentFieldsList().splice(index, 1);
        },

        moveWizardField(idx, dir) {
            const list = this.currentFieldsList();
            const target = idx + dir;
            if (target < 0 || target >= list.length) return;
            const temp = list[idx];
            list[idx] = list[target];
            list[target] = temp;
        },

        addChildTable() {
            const raw = (this.newChildName || '').trim();
            if (!raw) return;
            const snake = raw.toLowerCase().replace(/[^a-z0-9_]/g, '_');
            this.childTables.push({
                name: snake,
                label: raw,
                relation: this.newChildRelation || 'hasMany',
                fields: [
                    { name: 'title', label: 'Title', type: 'string', width: '50%', required: true, nullable: false, optionsText: '255', default: '' }
                ]
            });
            this.wizardTargetTable = this.childTables.length - 1;
            this.newChildName = '';
            this.newChildRelation = 'hasMany';
            this.showAddChildModal = false;
        },

        removeChildTable(idx) {
            this.childTables.splice(idx, 1);
            this.wizardTargetTable = 'root';
        },

        fieldsForGeneration() {
            return this.customFields
                .filter(field => field.name && field.name.trim())
                .map(field => {
                    const result = {
                        name: field.name.trim(),
                        label: field.label ? field.label.trim() : undefined,
                        type: field.type || 'string',
                        width: field.width || '50%',
                        required: !!field.required,
                        nullable: field.nullable !== undefined ? !!field.nullable : !field.required,
                        default: field.default || null,
                    };
                    if (field.type === 'select' && field.optionsText) {
                        const options = field.optionsText.split(',').map(value => value.trim()).filter(Boolean);
                        result.options = Object.fromEntries(options.map(label => [label.toLowerCase().replace(/[^a-z0-9_.-]+/g, '_'), label]));
                    } else if (field.optionsText) {
                        result.length = field.optionsText.trim();
                    }
                    return result;
                });
        },
        isGenerating: false,
        generateStage: '',
        resultMessage: '',
        resultData: null,
        autoMigrate: false,
        isMigrating: false,
        migrationSuccess: false,
        migrationOutput: '',
        installedSlices: [],
        slicesLoading: true,
        // Manage tab bar: the slice editor is grouped into
        // focused sections instead of one endless scroll.
        manageTab: 'structure',
        // Declaration-history entries for the selected
        // slice (Operate's trust layer, per slice).
        sliceHistory: [],
        sliceHistoryDiffs: {},
        selectedSlice: null,
        selectedTable: null,
        targetTable: '',
        selectTable(tbl) {
            this.selectedTable = tbl;
            this.targetTable = tbl ? tbl.name : '';
            this.syncStudioFields();
        },
        studioFields: [],
        // Editable UI config (Page & UI Architecture) - auto-detected from fields, fully editable
        uiQuickFilters: [],
        uiSummaryCards: [],
        uiSidebarFilters: [],
        uiBulkActions: ['delete', 'export'],
        // OBS-B: the selected slice's declared bulk-action entries
        // and directory columns, kept verbatim so the config
        // payload round-trips the Heart instead of rebuilding it.
        uiBulkActionsRaw: {},
        uiDeclaredColumns: [],
        uiPresentation: null,
        uiViews: ['table'],
        uiDefaultView: 'table',
        uiInlineEdit: [],
        uiDashboardWidgets: [],
        navRoles: [],
        navGroup: 'Work',
        navVisible: true,
        studioConfigSaving: false,
        showDiffModal: false,
        pendingDiff: '',
        pendingSavePayload: null,
        studioConfigMessage: '',
        // Form sections (Step 3: Create & Edit Form)
        uiFormSections: [],
        uiFormMode: 'drawer',
        uiFormInitialized: false,
        uiRowActions: { display: 'dropdown', items: [
            { handle: 'view', label: 'View', icon: 'eye', placement: 'inline' },
            { handle: 'edit', label: 'Edit', icon: 'pencil', placement: 'dropdown' },
            { handle: 'delete', label: 'Delete', icon: 'trash-2', placement: 'dropdown', danger: true },
        ]},
        uiInitialized: false,
        deletedStudioFields: [],
        isSavingStudioFields: false,
        studioRelations: [],
        isSavingStudioRelations: false,
        isRollingBack: false,

        syncStudioFields() {
            this.deletedStudioFields = [];
            if (!this.selectedTable || !Array.isArray(this.selectedTable.columns)) {
                this.studioFields = [];
                return;
            }
            const tableName = this.selectedTable.name;
            const isPrimary = this.selectedTable.is_primary;
            const manifestFields = isPrimary 
                ? (this.selectedSlice?.fields || {}) 
                : ((this.selectedSlice?.child_fields && this.selectedSlice.child_fields[tableName]) || {});

            const fieldsList = [];
            this.selectedTable.columns.forEach(col => {
                if (['id', 'created_at', 'updated_at', 'deleted_at'].includes(col.name)) {
                    return;
                }
                const meta = manifestFields[col.name] || {};
                const cType = meta.type || (col.type === 'varchar' ? 'string' : (col.type === 'int' ? 'integer' : col.type)) || 'string';
                const cLabel = meta.label || (col.name.charAt(0).toUpperCase() + col.name.slice(1).replace(/_/g, ' '));
                const cNullable = meta.nullable !== undefined ? !!meta.nullable : (col.nullable !== undefined ? !!col.nullable : false);
                const isHidden = meta.hidden !== undefined ? !!meta.hidden : false;
                const showInForm = meta.show_in_form !== undefined ? !!meta.show_in_form : !isHidden;
                const showInList = meta.show_in_list !== undefined ? !!meta.show_in_list : !isHidden;

                fieldsList.push({
                    handle: col.name,
                    label: cLabel,
                    type: cType,
                    width: parseInt(meta.width) || (['text', 'json'].includes(cType) ? 100 : 50),
                    required: !cNullable,
                    nullable: cNullable,
                    hidden: isHidden,
                    show_in_form: showInForm,
                    show_in_list: showInList,
                    length: meta.length !== undefined && meta.length !== null ? String(meta.length) : (cType === 'decimal' ? '10,2' : (cType === 'string' ? '255' : '')),
                    default: meta.default !== undefined && meta.default !== null ? String(meta.default) : '',
                    optionsText: '',
                    is_existing: true
                });
            });

            if (fieldsList.length === 0) {
                fieldsList.push({
                    handle: 'name',
                    label: 'Name',
                    type: 'string',
                    width: 50,
                    required: true,
                    nullable: false,
                    length: 255,
                    default: '',
                    optionsText: '',
                    is_existing: false
                });
            }

            // OBS-B: the Heart's declared directory columns are
            // the list editor's truth for the primary table —
            // formatter, column header, sortable and "In Table"
            // membership hydrate from them. Without this the
            // field model rebuilt every column from defaults
            // (formatter 'text', the field's own label, every
            // table column shown) and the next config save
            // flattened the declared columns away.
            if (isPrimary && Array.isArray(this.uiDeclaredColumns) && this.uiDeclaredColumns.length) {
                const declaredByHandle = {};
                this.uiDeclaredColumns.forEach(c => { if (c && c.handle) declaredByHandle[c.handle] = c; });
                fieldsList.forEach(f => {
                    const dc = declaredByHandle[f.handle];
                    f.show_in_list = !!dc;
                    if (dc) {
                        f.formatter = dc.formatter || dc.type || f.formatter;
                        f.column_label = dc.label || null;
                        f.sortable = dc.sortable !== false;
                    }
                });
            }

            this.studioFields = fieldsList;
        },

        moveStudioFieldUp(fIdx) {
            if (fIdx <= 0) return;
            const temp = this.studioFields[fIdx];
            this.studioFields[fIdx] = this.studioFields[fIdx - 1];
            this.studioFields[fIdx - 1] = temp;
        },

        moveStudioFieldDown(fIdx) {
            if (fIdx >= this.studioFields.length - 1) return;
            const temp = this.studioFields[fIdx];
            this.studioFields[fIdx] = this.studioFields[fIdx + 1];
            this.studioFields[fIdx + 1] = temp;
        },

        onStudioRequiredToggle(field) {
            if (field.required) {
                field.nullable = false;
            } else {
                field.nullable = true;
            }
        },

        onStudioNullableToggle(field) {
            if (field.nullable) {
                field.required = false;
            } else {
                field.required = true;
            }
        },

        addStudioField() {
            const count = this.studioFields.length + 1;
            this.studioFields.push({
                handle: `field_${count}`,
                label: `Field ${count}`,
                type: 'string',
                width: 50,
                required: false,
                nullable: true,
                length: 255,
                default: '',
                optionsText: '',
                is_existing: false
            });
        },

        removeStudioField(fIdx) {
            const f = this.studioFields[fIdx];
            if (f.is_existing) {
                if (!confirm(`Are you sure you want to delete column '${f.handle}'? It will be dropped from the database upon running migration.`)) {
                    return;
                }
                this.deletedStudioFields.push(f.handle);
            }
            this.studioFields.splice(fIdx, 1);
        },

        applyStudioSchema() {
            if (this.coreLocked()) return this.refuseCore();
            const newCols = this.studioFields.filter(f => !f.is_existing && f.handle && f.handle.trim());
            const deletedCols = [...this.deletedStudioFields];

            this.isSavingStudioFields = true;
            this.fieldFeedback = '';

            fetch('/laraslice/wizard/sync-fields', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    slice: this.selectedSlice.name,
                    path: this.selectedSlice.path || '',
                    targetTable: this.targetTable,
                    new_fields: newCols.map(f => ({
                        name: f.handle.trim(),
                        type: f.type,
                        length: f.length || null,
                        nullable: !!f.nullable,
                        default: f.default || null
                    })),
                    deleted_fields: deletedCols,
                    all_fields: this.studioFields.map(f => ({
                        handle: (f.handle || f.name || '').trim(),
                        label: f.label,
                        type: f.type,
                        width: f.width,
                        required: !!f.required,
                        nullable: !!f.nullable,
                        hidden: !!f.hidden,
                        show_in_form: f.hidden ? false : (f.show_in_form !== undefined ? !!f.show_in_form : true),
                        show_in_list: f.hidden ? false : (f.show_in_list !== undefined ? !!f.show_in_list : true),
                        length: f.length || null,
                        default: f.default || null
                    })),
                    migrate: true
                })
            }).then(r => r.json()).then(d => {
                this.isSavingStudioFields = false;
                if (d.success) {
                    this.fieldFeedback = d.message;
                    this.deletedStudioFields = [];
                    this.loadSlices();
                } else {
                    alert(d.message || 'Schema synchronization failed');
                }
            }).catch(e => {
                this.isSavingStudioFields = false;
                alert('Error: ' + e.message);
            });
        },

        addStudioRelationship() {
            const src = this.selectedSlice?.models?.[0]?.handle || (this.selectedSlice?.tables_data?.[0]?.name ? this.selectedSlice.tables_data[0].name.replace(/s$/, '') : 'model');
            const other = this.selectedSlice?.models?.find(m => m.handle !== src);
            const tgt = other ? other.handle : 'user';
            this.studioRelations.push({
                source_model: src,
                type: 'belongsTo',
                model: tgt,
                foreign_key: (tgt ? (tgt + '_id') : ''),
                method: tgt || 'relation'
            });
        },

        removeStudioRelation(rIdx) {
            this.studioRelations.splice(rIdx, 1);
        },

        onStudioRelationTypeChange(rel) {
            if (rel.type === 'belongsTo') {
                rel.foreign_key = rel.model ? (rel.model + '_id') : '';
                rel.method = rel.model;
            } else if (rel.type === 'hasMany') {
                rel.foreign_key = rel.source_model ? (rel.source_model + '_id') : '';
                rel.method = rel.model ? (rel.model.endsWith('s') ? rel.model : rel.model + 's') : '';
            }
        },

        onStudioRelationTargetChange(rel) {
            this.onStudioRelationTypeChange(rel);
        },

        saveStudioRelationships() {
            if (this.coreLocked()) return this.refuseCore();
            this.isSavingStudioRelations = true;
            fetch('/laraslice/wizard/save-relationships', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    slice: this.selectedSlice.name,
                    path: this.selectedSlice.path || '',
                    relations: this.studioRelations
                })
            }).then(r => r.json()).then(d => {
                this.isSavingStudioRelations = false;
                if (d.success) {
                    alert(d.message || 'Relationships saved successfully!');
                    this.loadSlices();
                } else {
                    alert(d.message || 'Failed to save relationships');
                }
            }).catch(e => {
                this.isSavingStudioRelations = false;
                alert('Error: ' + e.message);
            });
        },

        /**
         * Phase 0 (Decision 7): core slices are read-only in the
         * Studio. Mutation entry points call this first; the
         * server enforces the same lock with a clean 403.
         */
        coreLocked(sliceOrName) {
            const sl = typeof sliceOrName === 'string'
                ? (this.installedSlices || []).find(x => x.name === sliceOrName)
                : (sliceOrName || this.selectedSlice);
            return !!(sl && sl.is_core);
        },
        refuseCore() {
            alert('This is a core LaraSlice slice — read-only in the Studio. Extend it from an app slice instead.');
            return true;
        },

        /**
         * Create → Manage flow: after a successful generate,
         * continue in the editor of record with the new
         * slice selected — the journey does not end at a
         * file list.
         */
        async openInManage() {
            await this.loadSlices();
            const wanted = String(this.projectName || '').toLowerCase().replace(/[^a-z0-9]/g, '');
            const match = this.installedSlices.find(s => String(s.name || '').toLowerCase().replace(/[^a-z0-9]/g, '') === wanted)
                || this.installedSlices[this.installedSlices.length - 1];
            this.mainTab = 'studio';
            if (match) this.selectSlice(match);
            try {
                const u = new URL(window.location.href);
                u.searchParams.set('mode', 'manage');
                window.history.replaceState({}, '', u);
            } catch (e) { /* standalone wizard: nothing to sync */ }
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        /**
         * Declaration history for one slice — the same
         * append-only record slice:history reads, filtered
         * to this slice's files. Feeds the Activity tab.
         */
        async loadSliceHistory(slice) {
            this.sliceHistory = [];
            this.sliceHistoryDiffs = {};
            if (!slice || !slice.name) return;
            try {
                const res = await fetch('/laraslice/wizard/declaration-history?name=' + encodeURIComponent(slice.name) + '&path=' + encodeURIComponent(slice.path || ''), { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                if (this.selectedSlice && this.selectedSlice.name === slice.name && (this.selectedSlice.path || '') === (slice.path || '')) {
                    this.sliceHistory = Array.isArray(data.data) ? data.data : [];
                }
            } catch (e) { /* history is best-effort */ }
        },

        async loadDeclarationDiff(entry) {
            if (!entry?.id) return;
            try {
                const response = await fetch('/laraslice/wizard/declaration-history/diff?id=' + encodeURIComponent(entry.id), { headers: { 'Accept': 'application/json' } });
                const data = await response.json();
                if (response.ok) this.sliceHistoryDiffs[entry.id] = data.diffs || {};
            } catch (e) { /* history diff is best-effort */ }
        },

        rollbackVersion(hist, hIdx) {
            if (!confirm(`Are you sure you want to rollback / restore '${this.selectedSlice.name}' to version ${hist.version}?`)) {
                return;
            }
            this.isRollingBack = true;
            fetch('/laraslice/wizard/rollback-version', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    slice: this.selectedSlice.name,
                    path: this.selectedSlice.path || '',
                    target_version: hist.version,
                    target_index: (typeof hIdx === 'number') ? hIdx : null,
                    target_date: hist.date || null
                })
            }).then(r => r.json()).then(d => {
                this.isRollingBack = false;
                if (d.success) {
                    alert(d.message || 'Version rollback successful!');
                    this.loadSlices();
                } else {
                    alert(d.message || 'Rollback failed');
                }
            }).catch(e => {
                this.isRollingBack = false;
                alert('Error: ' + e.message);
            });
        },

        newField: { name: '', type: 'string', nullable: true },
        builderMode: 'batch',
        showAddChildTable: false,
        isCreatingChildTable: false,
        childTableFeedback: '',
        newChildTable: {
            tableName: '',
            relationType: 'hasMany',
            foreignKey: '',
            fields: [
                { name: 'title', type: 'string', nullable: false },
                { name: 'price', type: 'decimal', nullable: false },
                { name: 'sku', type: 'string', nullable: true }
            ]
        },
        addChildTableField() {
            this.newChildTable.fields.push({ name: '', type: 'string', nullable: true });
        },
        removeChildTableField(idx) {
            if (this.newChildTable.fields.length > 1) {
                this.newChildTable.fields.splice(idx, 1);
            }
        },
        submitChildTable() {
            if (this.coreLocked()) return this.refuseCore();
            if (!this.newChildTable.tableName || this.newChildTable.tableName.trim() === '') {
                return alert('Please enter a valid Child Table Name (e.g. product_variants or product_images)');
            }
            const valid = this.newChildTable.fields.filter(f => f.name && f.name.trim() !== '');
            this.isCreatingChildTable = true;
            this.childTableFeedback = '';
            
            fetch('/laraslice/wizard/add-child-table', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    slice: this.selectedSlice.name,
                    path: this.selectedSlice.path || '',
                    tableName: this.newChildTable.tableName.trim(),
                    relationType: this.newChildTable.relationType,
                    foreignKey: this.newChildTable.foreignKey || null,
                    fields: valid,
                    migrate: true
                })
            }).then(r => r.json()).then(d => {
                this.isCreatingChildTable = false;
                if (d.success) {
                    this.childTableFeedback = d.message;
                    this.showAddChildTable = false;
                    this.newChildTable.tableName = '';
                    this.loadSlices();
                } else {
                    this.childTableFeedback = 'Error: ' + (d.message || 'Failed to add child table');
                }
            }).catch(e => {
                this.isCreatingChildTable = false;
                this.childTableFeedback = 'Error: ' + e.message;
            });
        },
        batchFields: [
            { name: '', type: 'string', length: '', nullable: true, default: '', unsigned: false }
        ],
        addBatchRow() {
            this.batchFields.push({ name: '', type: 'string', length: '', nullable: true, default: '', unsigned: false });
        },
        removeBatchRow(idx) {
            if (this.batchFields.length > 1) {
                this.batchFields.splice(idx, 1);
            }
        },
        submitBatchFields() {
            if (this.coreLocked()) return this.refuseCore();
            const valid = this.batchFields.filter(f => f.name && f.name.trim() !== '');
            if (valid.length === 0) return alert('At least one field name is required');
            this.isAddingField = true;
            this.fieldFeedback = '';
            fetch('/laraslice/wizard/add-fields-batch', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    slice: this.selectedSlice.name,
                    path: this.selectedSlice.path || '',
                    targetTable: this.targetTable,
                    fields: valid,
                    migrate: true
                })
            }).then(r => r.json()).then(d => {
                this.isAddingField = false;
                if (d.success) {
                    this.fieldFeedback = d.message;
                    this.batchFields = [{ name: '', type: 'string', length: '', nullable: true, default: '', unsigned: false }];
                    this.loadSlices();
                } else {
                    alert(d.message || 'Batch migration failed');
                }
            }).catch(e => {
                this.isAddingField = false;
                alert('Error: ' + e.message);
            });
        },
        isAddingField: false,
        fieldFeedback: '',
        navConfig: { title: '', icon: 'cube', order: 10, permission: '', permissions: [], url: '' },
        newPermInput: '',
        addPermissionToList() {
            if (!this.newPermInput || !this.newPermInput.trim()) return;
            let val = this.newPermInput.trim().toLowerCase();
            const slugBase = (this.selectedSlice?.name || '').replace(/([A-Z])/g, '_$1').toLowerCase().replace(/^_/, '').replace(/s$/, '');
            if (!val.includes('.')) {
                val = slugBase + '.' + val;
            }
            if (!this.navConfig.permissions) {
                this.navConfig.permissions = [];
            }
            if (!this.navConfig.permissions.includes(val)) {
                this.navConfig.permissions.push(val);
                if (!this.navConfig.permission) {
                    this.navConfig.permission = val;
                }
            }
            this.newPermInput = '';
        },
        init() {
            // A fresh Studio opens BLANK. Presets are one-click
            // cards below — auto-applying one on init made every
            // install open on a stranger's demo project.
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('port') === '1' || this.mainTab === 'porting') {
                this.showPortModal = true;
                // NOTE: Analyze is NOT auto-fired. The developer clicks it explicitly.
            }

            this.loadSlices();
        },
        loadSlices(append = false) {
            if (!append) {
                this.slicePage = 1;
                this.slicesLoading = true;
            }
            const params = new URLSearchParams({
                summary: '1',
                q: (this.sliceSearchQuery || '').trim(),
                domain: (this.sliceDomainFilter || '').trim(),
                page: String(this.slicePage || 1),
                per_page: String(this.slicePerPage || 100),
                grouped: '1',
            });
            const endpoint = lsWizardRoute('slices', '/laraslice/wizard/slices') + '?' + params.toString();
            fetch(endpoint, { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(d => {
                    this.slicesLoading = false;
                    const incoming = d.data || [];
                    if (append) {
                        const existingKeys = new Set((this.installedSlices || []).map(x => x.path || x.name));
                        const merged = [...(this.installedSlices || [])];
                        incoming.forEach(item => {
                            if (!existingKeys.has(item.path || item.name)) merged.push(item);
                        });
                        this.installedSlices = merged;
                    } else {
                        this.installedSlices = incoming;
                    }
                    this.sliceTotal = d.total ?? this.installedSlices.length;
                    this.sliceTotalInstalled = d.total_installed ?? this.installedSlices.length;
                    this.sliceHasMore = !!d.has_more;
                    const domSet = new Set(this.sliceDomains || []);
                    this.installedSlices.forEach(s => {
                        if (s.domain_label) domSet.add(s.domain_label);
                    });
                    if (this.sliceDomainFilter === '' && !append) {
                        this.sliceDomains = Array.from(domSet).sort();
                    }
                    if (!append && this.installedSlices.length > 0) {
                        const curName = this.selectedSlice ? this.selectedSlice.name : null;
                        let match = this.installedSlices.find(s => s.name === curName);
                        if (!match && !this.selectedSlice) {
                            // Deep link: ?mode=manage&slice=Notes must
                            // open Notes, not whichever slice sorts
                            // first. Only on first load — later loads
                            // (search, refresh) keep the user's pick.
                            const wanted = new URLSearchParams(window.location.search).get('slice');
                            if (wanted) {
                                const norm = (v) => String(v || '').toLowerCase().replace(/[^a-z0-9]/g, '');
                                match = this.installedSlices.find(s => norm(s.name) === norm(wanted) || norm(s.title) === norm(wanted));
                            }
                        }
                        this.selectSlice(match || this.installedSlices[0]);
                    }
                }).catch(e => { this.slicesLoading = false; console.error(e); });
        },
        onSliceSearchInput() {
            this.sliceWindowLimit = 50;
            this.loadSlices(false);
        },
        onSliceDomainChange() {
            this.sliceWindowLimit = 50;
            this.loadSlices(false);
        },
        loadMoreSlices() {
            if (!this.sliceHasMore) {
                this.sliceWindowLimit += 50;
                return;
            }
            this.slicePage = (this.slicePage || 1) + 1;
            this.sliceWindowLimit += 100;
            this.loadSlices(true);
        },
        displayedGroupSlices(grp) {
            return (grp?.slices || []).slice(0, this.sliceWindowLimit || 50);
        },
        async loadSliceImpact(slice) {
            if (!slice || !slice.name) {
                this.sliceImpact = null;
                return;
            }
            this.sliceImpactLoading = true;
            try {
                const url = lsWizardRoute('slice_impact', '/laraslice/wizard/slice-impact')
                    + '?slice=' + encodeURIComponent(slice.name);
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (res.ok) {
                    const d = await res.json();
                    if (d.success) this.sliceImpact = d.impact || null;
                }
            } catch (e) {
                console.error('Slice impact fetch error:', e);
            } finally {
                this.sliceImpactLoading = false;
            }
        },
        showToast(msg, type = 'success') {
            this.toastMessage = msg;
            this.toastType = type;
            setTimeout(() => { this.toastMessage = ''; }, 4500);
        },
        groupedSlices() {
            const groups = {};
            const query = (this.sliceSearchQuery || '').toLowerCase().trim();
            const list = (this.installedSlices || []).filter(s => {
                if (!query) return true;
                const nameMatch = (s.name || '').toLowerCase().includes(query);
                const titleMatch = (s.title || '').toLowerCase().includes(query);
                const domainMatch = ((s.domain || s.navigation?.group || '')).toLowerCase().includes(query);
                const appMatch = (s.app || s.super_domain || '').toLowerCase().includes(query);
                const modMatch = (s.module || '').toLowerCase().includes(query);
                return nameMatch || titleMatch || domainMatch || appMatch || modMatch;
            });

            list.forEach(s => {
                const appName = (s.app || s.super_domain || '').trim();
                const modName = (s.module || s.domain || s.navigation?.group || '').trim();
                let domain = '';
                if (appName && modName && appName.toLowerCase() !== modName.toLowerCase()) {
                    domain = `${appName} › ${modName}`;
                } else {
                    domain = appName || modName || 'General / Core';
                }

                if (!groups[domain]) {
                    groups[domain] = {
                        domain: domain,
                        slices: []
                    };
                }
                groups[domain].slices.push(s);
            });

            return Object.values(groups).map(g => {
                const totalModels = g.slices.reduce((sum, s) => {
                    const modelCount = s.models && s.models.length ? s.models.length : (s.tables_data && s.tables_data.length ? s.tables_data.length : 1);
                    return sum + modelCount;
                }, 0);
                const activeCount = g.slices.filter(s => s.active !== false).length;
                let status = 'active';
                if (activeCount === 0) {
                    status = 'disabled';
                } else if (activeCount < g.slices.length) {
                    status = 'partial';
                }
                return {
                    ...g,
                    totalModels,
                    activeCount,
                    status
                };
            });
        },
        toggleDomainCollapse(domainName) {
            this.collapsedDomains[domainName] = !this.collapsedDomains[domainName];
        },
        toggleSliceActive(slice, event) {
            if (event) event.stopPropagation();
            if (this.coreLocked(slice)) return this.refuseCore();
            const newActive = slice.active === false;
            fetch('/laraslice/wizard/toggle-slice', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    slice: slice.name,
                    active: newActive
                })
            }).then(r => r.json()).then(d => {
                if (d.success) {
                    slice.active = newActive;
                    this.showToast(d.message);
                } else {
                    alert(d.message || 'Could not update slice status');
                }
            }).catch(e => alert(e.message));
        },
        toggleDomainActive(domainName, event) {
            if (event) event.stopPropagation();
            const grp = this.groupedSlices().find(g => g.domain === domainName);
            const anyActive = grp ? grp.slices.some(s => s.active !== false) : true;
            const targetActive = !anyActive;

            fetch('/laraslice/wizard/toggle-domain', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    domain: domainName,
                    active: targetActive
                })
            }).then(r => r.json()).then(d => {
                if (d.success) {
                    this.showToast(`Domain [${domainName}] ${targetActive ? 'Enabled' : 'Disabled'}`);
                    this.loadSlices();
                } else {
                    alert(d.message || 'Error updating domain');
                }
            }).catch(e => alert(e.message));
        },
        seedSliceData(sliceName, event) {
            if (this.coreLocked(sliceName)) return this.refuseCore();
            if (event) event.stopPropagation();
            this.isActionRunning = true;
            this.actionStatusText = `Seeding ${sliceName}...`;
            fetch('/laraslice/wizard/seed-slice', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ slice: sliceName, count: 10 })
            }).then(r => r.json()).then(d => {
                this.isActionRunning = false;
                if (d.success) {
                    this.showToast(d.message);
                    this.loadSlices();
                } else {
                    alert(d.message || 'Seeding failed');
                }
            }).catch(e => {
                this.isActionRunning = false;
                alert(e.message);
            });
        },
        seedDomainData(domainName, event) {
            if (event) event.stopPropagation();
            this.isActionRunning = true;
            this.actionStatusText = `Seeding ${domainName} domain...`;
            fetch('/laraslice/wizard/seed-domain', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ domain: domainName, count: 10 })
            }).then(r => r.json()).then(d => {
                this.isActionRunning = false;
                if (d.success) {
                    this.showToast(d.message);
                    this.loadSlices();
                } else {
                    alert(d.message || 'Domain seeding failed');
                }
            }).catch(e => {
                this.isActionRunning = false;
                alert(e.message);
            });
        },
        wipeSliceData(sliceName, event) {
            if (this.coreLocked(sliceName)) return this.refuseCore();
            if (event) event.stopPropagation();
            if (!confirm(`Are you sure you want to wipe (truncate) all database records for slice [${sliceName}]? Code will remain intact.`)) return;
            fetch('/laraslice/wizard/wipe-slice', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ slice: sliceName })
            }).then(r => r.json()).then(d => {
                if (d.success) {
                    this.showToast(d.message);
                    this.loadSlices();
                } else {
                    alert(d.message || 'Wipe failed');
                }
            }).catch(e => alert(e.message));
        },
        wipeDomainData(domainName, event) {
            if (event) event.stopPropagation();
            if (!confirm(`Are you sure you want to wipe all database records for domain [${domainName}]?`)) return;
            fetch('/laraslice/wizard/wipe-domain', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ domain: domainName })
            }).then(r => r.json()).then(d => {
                if (d.success) {
                    this.showToast(d.message);
                    this.loadSlices();
                } else {
                    alert(d.message || 'Domain wipe failed');
                }
            }).catch(e => alert(e.message));
        },
        openDeleteModal(targetType, targetName, event) {
            if (event) event.stopPropagation();
            this.deleteModal = {
                open: true,
                targetType: targetType,
                targetName: targetName,
                mode: 'complete',
                isDeleting: false,
                errorMessage: ''
            };
        },
        confirmDelete() {
            this.deleteModal.isDeleting = true;
            this.deleteModal.errorMessage = '';
            const endpoint = this.deleteModal.targetType === 'domain'
                ? '/laraslice/wizard/destroy-domain'
                : '/laraslice/wizard/destroy-slice';
            const payload = this.deleteModal.targetType === 'domain'
                ? { domain: this.deleteModal.targetName, mode: this.deleteModal.mode }
                : { slice: this.deleteModal.targetName, mode: this.deleteModal.mode };

            fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            }).then(r => r.json()).then(d => {
                this.deleteModal.isDeleting = false;
                if (d.success) {
                    this.deleteModal.open = false;
                    this.showToast(d.message);
                    this.selectedSlice = null;
                    this.loadSlices();
                } else {
                    this.deleteModal.errorMessage = d.message || 'Operation failed';
                }
            }).catch(e => {
                this.deleteModal.isDeleting = false;
                this.deleteModal.errorMessage = e.message;
            });
        },
        async selectSlice(slice) {
            if (!slice) return;
            let hydrated = slice;
            if (slice._summary && !slice._hydrated) {
                try {
                    const base = lsWizardRoute('slice_show', '/laraslice/wizard/slices');
                    const url = `${base}/${encodeURIComponent(slice.name)}?path=${encodeURIComponent(slice.path || '')}`;
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    if (res.ok) {
                        const d = await res.json();
                        if (d.success && d.data) {
                            hydrated = Object.assign({}, slice, d.data, { _hydrated: true });
                            const idx = (this.installedSlices || []).findIndex(x => (x.path || x.name) === (slice.path || slice.name));
                            if (idx >= 0) this.installedSlices[idx] = hydrated;
                            if (d.impact) this.sliceImpact = d.impact;
                        }
                    }
                } catch (e) {
                    console.error('Lazy slice detail load failed:', e);
                }
            } else {
                this.loadSliceImpact(hydrated);
            }
            this.selectedSlice = hydrated;
            slice = hydrated;
            // Keep the deep link honest: the URL names the slice
            // Manage is actually showing.
            if (this.mainTab === 'studio' && slice.name) {
                try {
                    const u = new URL(window.location.href);
                    if (u.searchParams.get('slice') !== slice.name) {
                        u.searchParams.set('slice', slice.name);
                        window.history.replaceState({}, '', u);
                    }
                } catch (e) { /* standalone wizard: nothing to sync */ }
            }
            this.loadSliceHistory(slice);
            this.navRoles = Array.isArray(slice.navigation?.roles) ? [...slice.navigation.roles] : [];
            this.navGroup = slice.navigation?.group || slice.domain || 'General';
            this.navVisible = slice.navigation?.visible !== false;
            this.uiViews = Array.isArray(slice.ui?.directory?.views) ? [...slice.ui.directory.views] : ['table'];
            this.uiDefaultView = slice.ui?.directory?.default_view || 'table';
            this.uiInlineEdit = Array.isArray(slice.ui?.directory?.inline_edit) ? [...slice.ui.directory.inline_edit] : [];
            this.uiDashboardWidgets = Array.isArray(slice.ui?.dashboard?.widgets) ? [...slice.ui.dashboard.widgets] : [];
            // OBS-B: hydrate the rest of the UI editor state from
            // the slice's DECLARED ui. buildUiConfig() sends these
            // sections back in the save payload, so any section
            // left to field-derived reconstruction would silently
            // rewrite the Heart's declarations on save — and the
            // preview diff showed the reconstruction, not the
            // user's change (a one-setting edit produced a
            // 10,247-char diff). Declared state wins; derivation
            // remains the fallback for slices declaring nothing.
            const dirUi = slice.ui?.directory || {};
            this.uiQuickFilters = Array.isArray(dirUi.quick_filters) ? JSON.parse(JSON.stringify(dirUi.quick_filters)) : [];
            this.uiSidebarFilters = Array.isArray(dirUi.sidebar_filters) ? JSON.parse(JSON.stringify(dirUi.sidebar_filters)) : [];
            this.uiSummaryCards = Array.isArray(dirUi.summary_cards) ? JSON.parse(JSON.stringify(dirUi.summary_cards)) : [];
            // Only when the Heart declares at least one of the
            // three does derivation stand down; a slice declaring
            // none still gets field-derived suggestions when the
            // UI editor opens.
            this.uiInitialized = ('quick_filters' in dirUi) || ('sidebar_filters' in dirUi) || ('summary_cards' in dirUi);
            const formsUi = slice.ui?.forms || {};
            this.uiFormMode = formsUi.mode || formsUi.presentation || 'drawer';
            if (Array.isArray(formsUi.sections) && formsUi.sections.length) {
                this.uiFormSections = formsUi.sections.map(s => ({
                    title: s.title || s.name || 'Section',
                    description: s.description || '',
                    columns: s.grid || s.columns || 2,
                    fields: JSON.parse(JSON.stringify(s.fields || [])),
                    raw: JSON.parse(JSON.stringify(s)),
                }));
                this.uiFormInitialized = true;
            } else {
                this.uiFormSections = [];
                this.uiFormInitialized = false;
            }
            // Bulk actions are membership-only in this editor —
            // labels/icons are never edited here, so keep the
            // declared entries verbatim for the payload.
            this.uiBulkActionsRaw = {};
            if (Array.isArray(dirUi.bulk_actions)) {
                dirUi.bulk_actions.forEach(b => {
                    if (b && typeof b === 'object' && b.handle) this.uiBulkActionsRaw[b.handle] = JSON.parse(JSON.stringify(b));
                });
            }
            // Declared directory columns hydrate the list editor
            // in syncStudioFields() (formatter, header label,
            // sortable, membership).
            this.uiDeclaredColumns = Array.isArray(dirUi.columns) ? JSON.parse(JSON.stringify(dirUi.columns)) : [];
            this.uiPresentation = slice.ui?.presentation ? JSON.parse(JSON.stringify(slice.ui.presentation)) : null;
            // Hydrate workflow editor from manifest (Slice Studio GitOps)
            if (slice.workflow && typeof slice.workflow === 'object') {
                this.workflowConfig = JSON.parse(JSON.stringify(slice.workflow));
                if (!Array.isArray(this.workflowConfig.states)) this.workflowConfig.states = [];
                if (!Array.isArray(this.workflowConfig.transitions)) this.workflowConfig.transitions = [];
                this.includeWorkflow = this.workflowConfig.enabled !== false;
            } else if (slice.workflow === true) {
                this.initDefaultWorkflow();
                this.includeWorkflow = true;
            } else {
                this.workflowConfig = this.workflowConfig || null;
            }
            const bas = slice.ui?.directory?.bulk_actions;
            if (Array.isArray(bas) && bas.length) {
                this.uiBulkActions = bas.map(b => typeof b === 'string' ? b : (b.handle || b.slug || 'action'));
            }
            if (slice.ui?.directory?.row_actions) {
                this.uiRowActions = JSON.parse(JSON.stringify(slice.ui.directory.row_actions));
            }
            this.loadAuditLogs(slice.name);
            const primary = (slice.tables_data || []).find(t => t.is_primary) || (slice.tables_data || [])[0] || null;
            this.selectedTable = primary;
            this.targetTable = primary ? primary.name : '';
            this.studioRelations = Array.isArray(slice.relations) ? JSON.parse(JSON.stringify(slice.relations)) : [];
            this.syncStudioFields();

            const slugBase = (slice.name || '').replace(/([A-Z])/g, '_$1').toLowerCase().replace(/^_/, '').replace(/s$/, '');
            const defaultPerms = [
                slugBase + '.view',
                slugBase + '.create',
                slugBase + '.edit',
                slugBase + '.delete'
            ];
            const rawPerms = Array.isArray(slice.permissions) && slice.permissions.length > 0
                ? slice.permissions
                : defaultPerms;
            const perms = rawPerms.map(p => {
                if (typeof p === 'object' && p !== null) {
                    return p.slug || p.name || p.key || JSON.stringify(p);
                }
                return String(p);
            });

            this.navConfig = {
                title: slice.navigation?.title || slice.title || slice.name,
                icon: slice.navigation?.icon || slice.icon || 'cube',
                order: slice.navigation?.order || 10,
                permission: slice.navigation?.permission || (perms[0] || ''),
                permissions: perms,
                url: slice.navigation?.url || ('/' + (slice.tables_data?.[0]?.name || slice.name.replace(/([A-Z])/g, '_$1').toLowerCase().replace(/^_/, ''))),
                group: slice.navigation?.group || slice.domain || '',
                hidden: !!(slice.navigation?.hidden || (slice.navigation?.visible === false)),
                redirect_old: true,
                children: Array.isArray(slice.navigation?.children)
                    ? slice.navigation.children.map(c => ({
                        label: c.label || c.title || '',
                        url: c.url || c.route || '',
                        route: c.route || c.url || '',
                        icon: c.icon || ''
                    }))
                    : []
            };
            this.newPermInput = '';

            // Notify AI Copilot of selected slice context
            try {
                window.dispatchEvent(new CustomEvent('laraslice-slice-selected', {
                    detail: {
                        name: slice.name,
                        title: slice.title || slice.name,
                        domain: slice.domain || '',
                        version: slice.version || '1.0.0',
                        description: slice.description || '',
                        tables_data: slice.tables_data || [],
                        child_tables: slice.child_tables || [],
                        fields: slice.fields || {},
                        permissions: perms,
                        navigation: this.navConfig
                    }
                }));
            } catch (e) {}
        },
                renderNavIcon(icon) {
            const name = (icon || 'box').toLowerCase().trim();
            const svgs = {
                'box': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>',
                'shopping-bag': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>',
                'users': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
                'user': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
                'shield': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
                'shield-check': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>',
                'settings': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg>',
                'file-text': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/></svg>',
                'pie-chart': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/></svg>',
                'layout-dashboard': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>',
                'wallet': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>',
                'bell': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>',
                'message-square': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
                'boxes': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.97 12.92A2 2 0 0 0 2 14.63v3.24a2 2 0 0 0 .97 1.71l3 1.8a2 2 0 0 0 2.06 0L12 19v-5.5l-5-3-4.03 2.42Z"/><path d="m7 16.5-4.74-2.85"/><path d="m7 16.5 5-3"/><path d="M7 16.5v5.17"/><path d="M12 13.5V19l3.97 2.38a2 2 0 0 0 2.06 0l3-1.8a2 2 0 0 0 .97-1.71v-3.24a2 2 0 0 0-.97-1.71L17 10.5l-5 3Z"/><path d="m17 16.5-5-3"/><path d="m17 16.5 4.74-2.85"/><path d="M17 16.5v5.17"/><path d="M7.97 4.42A2 2 0 0 0 7 6.13v4.37l5 3 5-3V6.13a2 2 0 0 0-.97-1.71l-3-1.8a2 2 0 0 0-2.06 0l-3 1.8Z"/><path d="M12 8 7.26 5.15"/><path d="m12 8 4.74-2.85"/><path d="M12 13.5V8"/></svg>',
                'tag': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2H2v10l9.29 9.29c.94.94 2.48.94 3.42 0l6.58-6.58c.94-.94.94-2.48 0-3.42L12 2Z"/><path d="M7 7h.01"/></svg>',
                'activity': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>',
                'smartphone': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/></svg>',
                'database': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/><path d="M3 12c0 1.66 4 3 9 3s9-1.34 9-3"/></svg>',
                'folder': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/></svg>',
                'credit-card': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>',
                'layers': '<svg class="size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.9a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/></svg>'
            };
            return svgs[name] || svgs['box'];
        },
        moveSubmenu(index, direction) {
            if (!this.navConfig || !Array.isArray(this.navConfig.children)) return;
            const target = index + direction;
            if (target < 0 || target >= this.navConfig.children.length) return;
            const item = this.navConfig.children.splice(index, 1)[0];
            this.navConfig.children.splice(target, 0, item);
        },
        formatPerm(p) {
            if (typeof p === 'object' && p !== null) {
                return p.slug || p.name || p.key || '';
            }
            return String(p || '');
        },
        submitField() {
            if (this.coreLocked()) return this.refuseCore();
            if (!this.newField.name) return alert('Field name required');
            this.isAddingField = true;
            this.fieldFeedback = '';
            fetch('/laraslice/wizard/add-field', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    slice: this.selectedSlice.name,
                    path: this.selectedSlice.path || '',
                    targetTable: this.targetTable,
                    field: this.newField.name,
                    type: this.newField.type,
                    nullable: this.newField.nullable,
                    migrate: true
                })
            }).then(r => r.json()).then(d => {
                this.isAddingField = false;
                if (d.success) {
                    this.fieldFeedback = d.message;
                    this.newField.name = '';
                    this.loadSlices();
                } else {
                    alert(d.message || 'Failed');
                }
            }).catch(e => {
                this.isAddingField = false;
                alert('Error: ' + e.message);
            });
        },
        submitNavigation() {
            if (this.coreLocked()) return this.refuseCore();
            fetch('/laraslice/wizard/update-navigation', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    slice: this.selectedSlice.name,
                    path: this.selectedSlice.path || '',
                    ...this.navConfig
                })
            }).then(r => r.json()).then(d => {
                if (d.success) {
                    alert('Navigation updated for ' + this.selectedSlice.name + '!');
                    this.loadSlices();
                }
            });
        },
        async saveStudioConfig() {
            if (!this.selectedSlice) return;
            this.studioConfigSaving = true;
            this.studioConfigMessage = '';
            try {
                const payload = this.buildStudioConfigPayload();
                // Preview diff before overwrite — no silent writes
                const previewRes = await fetch(`${lsWizardRoute('preview_studio_config', '/laraslice/wizard/preview-studio-config')}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': lsWizardCsrf(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(payload),
                });
                const preview = await previewRes.json();
                if (!preview.success) {
                    this.studioConfigMessage = preview.message || 'Could not build diff';
                    return;
                }
                if (!preview.changed) {
                    this.studioConfigMessage = 'No changes to save.';
                    return;
                }
                this.pendingDiff = preview.diff;
                this.pendingSavePayload = payload;
                this.showDiffModal = true;
                return;
            } catch (e) {
                this.studioConfigMessage = e.message || String(e);
            } finally {
                this.studioConfigSaving = false;
            }
        },
        buildStudioConfigPayload() {
                const ui = this.buildUiConfig();
                // OBS-B: only slices that declare a dashboard (or
                // have widgets staged in the editor) send one —
                // the unconditional block used to create an
                // enabled dashboard on slices that never had one.
                if (this.selectedSlice.ui?.dashboard || (this.uiDashboardWidgets || []).length) {
                    ui.dashboard = { ...(this.selectedSlice.ui?.dashboard || {}), enabled: true, widgets: this.uiDashboardWidgets || [] };
                }
                // OBS-B: start from the slice's declared navigation
                // and overlay only values that actually differ
                // (compared against the reader defaults for keys
                // the Heart does not declare). The payload used to
                // rebuild the whole block from editor defaults, so
                // every save materialized roles/visible/hidden —
                // and could restate icon/order/group — into Hearts
                // that never declared them.
                const curNav = this.selectedSlice.navigation || {};
                const navigation = { ...curNav };
                const wantRoles = this.navRoles || [];
                if (JSON.stringify(wantRoles) !== JSON.stringify(curNav.roles || [])) navigation.roles = wantRoles;
                const wantVisible = this.navVisible !== false;
                if (wantVisible !== (curNav.visible !== false)) navigation.visible = wantVisible;
                const wantLabel = this.navConfig?.title || curNav.label || this.selectedSlice.title || this.selectedSlice.name;
                if (wantLabel !== undefined && wantLabel !== curNav.label) navigation.label = wantLabel;
                const wantIcon = this.navConfig?.icon || curNav.icon || 'package';
                if (wantIcon !== curNav.icon) navigation.icon = wantIcon;
                const wantGroup = this.navGroup || this.navConfig?.group || curNav.group || 'General';
                if (wantGroup !== curNav.group) navigation.group = wantGroup;
                const wantOrder = this.navConfig?.order || curNav.order || 50;
                if (wantOrder !== curNav.order) navigation.order = wantOrder;
                const wantHidden = !!this.navConfig?.hidden;
                if (wantHidden !== !!curNav.hidden) navigation.hidden = wantHidden;
                const workflowPayload = this.includeWorkflow && this.workflowConfig
                    ? {
                        enabled: true,
                        state_field: this.workflowConfig.state_field || this.workflowConfig.state_column || 'status',
                        initial_state: this.workflowConfig.initial_state || (this.workflowConfig.states?.[0]?.slug || 'draft'),
                        states: this.workflowConfig.states || [],
                        transitions: this.workflowConfig.transitions || [],
                    }
                    : (this.includeWorkflow === false ? { enabled: false, states: [], transitions: [] } : null);
                return {
                    slice: this.selectedSlice.name,
                    path: this.selectedSlice.path || '',
                    ui,
                    navigation,
                    ...(workflowPayload !== null ? { workflow: workflowPayload } : {}),
                };
        },
        async confirmStudioSave() {
            if (!this.pendingSavePayload) return;
            this.showDiffModal = false;
            this.studioConfigSaving = true;
            try {
                const res = await fetch(`${lsWizardRoute('save_studio_config', '/laraslice/wizard/save-studio-config')}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': lsWizardCsrf(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(this.pendingSavePayload),
                });
                const data = await res.json();
                this.studioConfigMessage = data.message || (data.success ? 'Saved' : 'Save failed');
                if (data.version_history) this.selectedSlice.version_history = data.version_history;
                if (data.ui) this.selectedSlice.ui = data.ui;
                if (data.navigation) this.selectedSlice.navigation = data.navigation;
                if (data.workflow !== undefined) this.selectedSlice.workflow = data.workflow;
            } catch (e) {
                this.studioConfigMessage = e.message || String(e);
            } finally {
                this.studioConfigSaving = false;
                this.pendingSavePayload = null;
                this.pendingDiff = '';
            }
        },
        async saveStudioConfigLegacy() {
            if (!this.selectedSlice) return;
            this.studioConfigSaving = true;
            this.studioConfigMessage = '';
            try {
                const ui = this.buildUiConfig();
                ui.dashboard = { enabled: true, widgets: this.uiDashboardWidgets || [] };
                const navigation = {
                    roles: this.navRoles || [],
                    visible: this.navVisible !== false,
                    label: this.navConfig?.title || this.selectedSlice.navigation?.label || this.selectedSlice.title || this.selectedSlice.name,
                    icon: this.navConfig?.icon || this.selectedSlice.navigation?.icon || 'package',
                    group: this.navGroup || this.navConfig?.group || this.selectedSlice.navigation?.group || 'General',
                    order: this.navConfig?.order || 50,
                    hidden: !!this.navConfig?.hidden,
                };
                const workflowPayload = this.includeWorkflow && this.workflowConfig
                    ? {
                        enabled: true,
                        state_field: this.workflowConfig.state_field || this.workflowConfig.state_column || 'status',
                        initial_state: this.workflowConfig.initial_state || (this.workflowConfig.states?.[0]?.slug || 'draft'),
                        states: this.workflowConfig.states || [],
                        transitions: this.workflowConfig.transitions || [],
                    }
                    : (this.includeWorkflow === false ? { enabled: false, states: [], transitions: [] } : null);
                const res = await fetch(`${lsWizardRoute('save_studio_config', '/laraslice/wizard/save-studio-config')}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': lsWizardCsrf(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        slice: this.selectedSlice.name,
                        path: this.selectedSlice.path || '',
                        ui,
                        navigation,
                        ...(workflowPayload !== null ? { workflow: workflowPayload } : {}),
                    }),
                });
                const data = await res.json();
                if (!res.ok || data.success === false) throw new Error(data.message || 'Save failed');
                this.studioConfigMessage = data.message || 'Saved';
                if (data.version) this.selectedSlice.version = data.version;
                if (data.version_history) this.selectedSlice.version_history = data.version_history;
                if (data.ui) this.selectedSlice.ui = data.ui;
                if (data.navigation) this.selectedSlice.navigation = data.navigation;
                if (data.workflow !== undefined) this.selectedSlice.workflow = data.workflow;
                if (this.navGroup) {
                    this.selectedSlice.navigation = this.selectedSlice.navigation || {};
                    this.selectedSlice.navigation.group = this.navGroup;
                }
            } catch (e) {
                this.studioConfigMessage = e.message || String(e);
            } finally {
                this.studioConfigSaving = false;
            }
        },
        async syncManifestPrefer(prefer = 'json') {
            if (!this.selectedSlice) return;
            this.studioConfigSaving = true;
            try {
                const res = await fetch(`${lsWizardRoute('sync_manifest', '/laraslice/wizard/sync-manifest')}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': lsWizardCsrf(),
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ slice: this.selectedSlice.name, path: this.selectedSlice.path || '', prefer }),
                });
                const data = await res.json();
                this.studioConfigMessage = data.message || (data.success ? 'Synced' : 'Sync failed');
                if (data.ui) this.selectedSlice.ui = data.ui;
                if (data.navigation) this.selectedSlice.navigation = data.navigation;
            } catch (e) {
                this.studioConfigMessage = e.message || String(e);
            } finally {
                this.studioConfigSaving = false;
            }
        },
        generateDomainSuite(domain, slicesList) {
            const domainName = (domain || this.domain || 'General').trim();
            const rawSlices = slicesList || (this.projectName.includes(',') ? this.projectName.split(',').map(s => s.trim()).filter(Boolean) : [this.projectName.trim()]);
            const slices = rawSlices.filter(Boolean);

            if (!slices || slices.length === 0) {
                return alert('Please enter at least one Slice Name');
            }

            this.saveActiveSliceData();

            this.isGenerating = true;
            this.resultMessage = '';
            this.resultData = null;
            this.migrationSuccess = false;
            this.migrationOutput = '';
            // B5: staged progress — poll the stage endpoint while
            // the domain suite generates (same pattern as
            // single-generate).
            this.generateStage = 'Starting…';
            const progressId = 'gen-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 8);
            const progressTimer = setInterval(() => {
                fetch('/laraslice/wizard/generate-progress?id=' + encodeURIComponent(progressId), { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(d => { if (d && d.label) this.generateStage = d.label; })
                    .catch(() => {});
            }, 800);

            const sliceSchemas = {};
            slices.forEach(sName => {
                const sData = this.multiSliceData[sName] || { fields: this.customFields, childTables: this.childTables };
                const rawFields = (sName === this.activeSliceName()) ? this.customFields : (sData.fields || []);
                const rawChild = (sName === this.activeSliceName()) ? this.childTables : (sData.childTables || []);

                const formattedFields = rawFields
                    .filter(field => field.name && field.name.trim())
                    .map(field => {
                        const result = {
                            name: field.name.trim(),
                            label: field.label ? field.label.trim() : undefined,
                            type: field.type || 'string',
                            width: field.width || '50%',
                            required: !!field.required,
                            nullable: field.nullable !== undefined ? !!field.nullable : !field.required,
                            default: field.default || null,
                        };
                        if (field.type === 'select' && field.optionsText) {
                            const options = field.optionsText.split(',').map(value => value.trim()).filter(Boolean);
                            result.options = Object.fromEntries(options.map(label => [label.toLowerCase().replace(/[^a-z0-9_.-]+/g, '_'), label]));
                        } else if (field.optionsText) {
                            result.length = field.optionsText.trim();
                        }
                        return result;
                    });

                sliceSchemas[sName] = {
                    fields: formattedFields,
                    childTables: rawChild,
                    ui: (this.multiSliceData[sName] && this.multiSliceData[sName].ui) ? this.multiSliceData[sName].ui : this.buildUiConfig()
                };
            });

            fetch('/laraslice/wizard/domain-suite', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    domain: domainName,
                    slices: slices,
                    sliceSchemas: sliceSchemas,
                    namespace: this.namespace,
                    author: this.author,
                    workflow: this.includeWorkflow,
                    workflowConfig: this.includeWorkflow ? this.workflowConfig : null,
                    roles: this.selectedRolesForGeneration(),
                    includeApi: this.includeApi,
                    flutter: this.includeFlutter,
                    runMigration: this.autoMigrate,
                    progress_id: progressId
                })
            }).then(r => r.json()).then(d => {
                clearInterval(progressTimer);
                this.generateStage = '';
                this.isGenerating = false;
                if (d.success) {
                    this.resultMessage = d.message;
                    const domainSlug = domainName.toLowerCase().replace(/[^a-z0-9_]/g, '_');
                    const allCreated = (d.created && d.created.length > 0) ? d.created : slices.map(s => {
                        const slSlug = s.toLowerCase().replace(/[^a-z0-9_]/g, '_');
                        const plSlug = slSlug.endsWith('s') ? slSlug : slSlug + 's';
                        return {
                            name: s,
                            web_url: '/' + domainSlug + '/' + plSlug,
                            api_url: '/api/' + domainSlug + '/' + plSlug + '/list',
                            path: 'app/Slices/' + domainName + '/' + s
                        };
                    });
                    const firstItem = allCreated[0] || {};
                    this.resultData = {
                        path: 'app/Slices/' + domainName,
                        web_url: firstItem.web_url || ('/' + domainSlug),
                        api_url: firstItem.api_url || ('/api/' + domainSlug),
                        created: allCreated,
                        allSlices: allCreated
                    };
                    this.migrationSuccess = !!d.migrated;
                    this.migrationOutput = d.migrationOutput || '';
                    this.loadSlices();
                } else {
                    this.resultMessage = 'Generation failed: ' + (d.message || 'Unknown error');
                }
            }).catch(e => {
                clearInterval(progressTimer);
                this.generateStage = '';
                this.isGenerating = false;
                this.resultMessage = 'Error: ' + e.message;
            });
        },
        refreshUiFromFields() {
            // Auto-detect UI config from studioFields - called on demand, preserves manual edits otherwise
            const fields = this.studioFields || [];
            const label = (h) => h.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
            this.uiQuickFilters = fields
                .filter(f => f.type === 'foreign_id' || (f.handle && (f.handle.includes('status') || f.handle.includes('type') || f.handle.includes('category'))))
                .map(f => ({
                    field: f.handle, handle: f.handle,
                    label: f.label || label(f.handle),
                    type: 'select', searchable: true, is_searchable: true,
                    options_from: 'distinct:' + f.handle,
                }));
            this.uiSummaryCards = fields
                .filter(f => f.type === 'decimal' || (f.handle && (f.handle.includes('amount') || f.handle.includes('total') || f.handle.includes('price') || f.handle.includes('balance'))))
                .map(f => ({
                    handle: f.handle, label: f.label || label(f.handle),
                    aggregate: 'sum', formatter: 'money',
                }));
            this.uiSidebarFilters = fields
                .filter(f => f.type === 'date' || f.type === 'datetime' || (f.handle && (f.handle.includes('_at') || f.handle.includes('date'))))
                .slice(0, 2)
                .map(f => ({ handle: f.handle, label: f.label || label(f.handle), type: 'date_range' }));
            this.uiInitialized = true;
        },
        refreshFormSections() {
            // Auto-generate form sections from studioFields
            const fields = (this.studioFields || [])
                .filter(f => f.show_in_form !== false && f.handle && f.handle.trim() && !['id', 'created_at', 'updated_at', 'deleted_at'].includes(f.handle))
                .map(f => ({
                    handle: f.handle,
                    label: f.label || f.handle.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase()),
                    span: (f.width === 100 ? 2 : 1),
                    width: f.width || 50,
                    searchable: f.type === 'foreign_id' || f.handle.endsWith('_id') || !!f.searchable,
                    type: f.type || 'text',
                }));
            // Group: put foreign keys and searchable in first section, rest in second if many fields
            if (fields.length <= 8) {
                this.uiFormSections = [{ title: 'General Information', description: '', columns: 2, fields: fields }];
            } else {
                const primary = fields.filter(f => f.searchable || f.type === 'foreign_id');
                const rest = fields.filter(f => !(f.searchable || f.type === 'foreign_id'));
                this.uiFormSections = [
                    { title: 'General Information', description: '', columns: 2, fields: primary.length ? primary : fields.slice(0, 6) },
                    { title: 'Additional Details', description: '', columns: 2, fields: primary.length ? rest : fields.slice(6) },
                ].filter(s => s.fields.length);
            }
            this.uiFormInitialized = true;
        },
        buildUiConfig() {
            const shownFields = (this.studioFields || [])
                .filter(f => f.show_in_list !== false && f.handle && f.handle.trim());
            const modelColumn = (f) => ({
                handle: f.handle,
                key: f.handle,
                label: f.column_label || f.label || f.handle.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase()),
                type: f.formatter || 'text',
                formatter: f.formatter || 'text',
                sortable: f.sortable !== false,
                searchable: true
            });
            const declaredCols = Array.isArray(this.uiDeclaredColumns) ? this.uiDeclaredColumns : [];
            let activeCols;
            if (declaredCols.length) {
                // OBS-B: declared columns lead. Their order and
                // unmodelled keys (subtitle_from, badge_from,
                // inferred_from, ...) survive verbatim; the field
                // model overlays only the keys the list editor
                // edits; computed columns with no field behind
                // them (timeLogged, users) carry through
                // untouched; a declared column whose field was
                // unchecked drops out; newly checked fields append
                // in field order.
                const shownByHandle = {};
                shownFields.forEach(f => { shownByHandle[f.handle] = f; });
                const allHandles = new Set((this.studioFields || []).map(f => f.handle));
                const declaredHandles = new Set(declaredCols.map(c => c && c.handle).filter(Boolean));
                activeCols = [];
                declaredCols.forEach(dc => {
                    if (!dc || !dc.handle) return;
                    const f = shownByHandle[dc.handle];
                    if (f) {
                        const entry = { ...dc, ...modelColumn(f) };
                        // Keys the declaration does not carry are
                        // not the model's to materialize.
                        if (!('searchable' in dc)) delete entry.searchable;
                        if (!('sortable' in dc)) delete entry.sortable;
                        activeCols.push(entry);
                    } else if (!allHandles.has(dc.handle)) {
                        activeCols.push(dc);
                    }
                });
                shownFields.forEach(f => { if (!declaredHandles.has(f.handle)) activeCols.push(modelColumn(f)); });
            } else {
                activeCols = shownFields.map(modelColumn);
            }

            // Use editable UI state (auto-detect on first use, then preserve manual edits)
            if (!this.uiInitialized) this.refreshUiFromFields();
            const quickFilters = this.uiQuickFilters;

            const formFields = (this.studioFields || [])
                .filter(f => f.show_in_form !== false && f.handle && f.handle.trim() && !['id', 'created_at', 'updated_at', 'deleted_at'].includes(f.handle))
                .map(f => ({
                    handle: f.handle,
                    span: (f.width === 100 ? 2 : 1),
                    width: f.width || 50,
                    searchable: f.type === 'foreign_id' || f.handle.endsWith('_id') || !!f.searchable
                }));

            // Use editable form sections (auto-generate on first use, preserve manual edits)
            if (!this.uiFormInitialized) this.refreshFormSections();
            const sections = this.uiFormSections.length > 0 ? this.uiFormSections.map(s => {
                if (s.raw) {
                    // OBS-B: a section hydrated from the Heart
                    // keeps its declared shape — only the keys it
                    // already carries (plus title/grid/fields,
                    // which the editor manages) are emitted back.
                    const out = { ...s.raw, title: s.title, grid: s.columns || 2, fields: s.fields };
                    if ('name' in s.raw) out.name = s.title;
                    if ('columns' in s.raw) out.columns = s.columns || 2;
                    if ('description' in s.raw || s.description) out.description = s.description || '';
                    return out;
                }
                return {
                    name: s.title, title: s.title, description: s.description || '',
                    grid: s.columns || 2, columns: s.columns || 2,
                    fields: s.fields,
                };
            }) : [
                { name: 'General Information', title: 'General Information', grid: 2, columns: 2, fields: [{ handle: 'name', span: 1, width: 50, searchable: false }] }
            ];

            return {
                presentation: this.uiPresentation || { create: 'drawer', edit: 'drawer' },
                directory: {
                    presentation: 'table',
                    columns: activeCols.length > 0 ? activeCols : [
                        { handle: 'name', key: 'name', label: 'Name', type: 'text', sortable: true, searchable: true }
                    ],
                    quick_filters: quickFilters,
                    sidebar_filters: this.uiSidebarFilters,
                    summary_cards: this.uiSummaryCards,
                    bulk_actions: (this.uiBulkActions || []).map(ba => {
                        if (typeof ba === 'object') return ba;
                        // OBS-B: a declared entry round-trips
                        // verbatim — this editor toggles membership
                        // only, so a re-synthesized label would
                        // rename 'Export Selected' to 'Export' on
                        // every unrelated save.
                        if (this.uiBulkActionsRaw && this.uiBulkActionsRaw[ba]) return this.uiBulkActionsRaw[ba];
                        return { handle: ba, label: ba.charAt(0).toUpperCase() + ba.slice(1), type: ba === 'delete' ? 'native' : (ba === 'export' ? 'native' : 'workflow') };
                    }),
                    row_actions: this.uiRowActions || { display: 'dropdown', items: [
                        { handle: 'view', label: 'View', icon: 'eye', placement: 'inline' },
                        { handle: 'edit', label: 'Edit', icon: 'pencil', placement: 'dropdown' },
                        { handle: 'delete', label: 'Delete', icon: 'trash-2', placement: 'dropdown', danger: true },
                    ]},
                    views: this.uiViews || ['table'],
                    default_view: this.uiDefaultView || 'table',
                    inline_edit: this.uiInlineEdit || [],
                },
                forms: {
                    mode: this.uiFormMode,
                    presentation: this.uiFormMode,
                    sections: sections
                }
            };
        },

        async generateSlice() {
            if (!this.projectName || this.projectName.trim() === '') {
                return alert('Please enter a Slice Name');
            }
            if (this.projectName.includes(',') && this.domain) {
                return this.generateDomainSuite(this.domain, this.projectName.split(',').map(s => s.trim()).filter(Boolean));
            }
            // Structural gate: an empty model scaffolds an
            // empty shell. That is sometimes intended (a
            // container slice), so it stays possible — but
            // never silent. (The audit walked to Generate
            // with 0 fields and nothing objected.)
            if ((this.customFields || []).length === 0) {
                const msg = `'${this.projectName}' has no fields defined yet. Generating now scaffolds an empty shell — no table columns beyond the id and timestamps. Add fields in step 2, or generate the shell deliberately.`;
                const ok = window.lsConfirm
                    ? await window.lsConfirm(msg, 'Generate empty shell')
                    : confirm(msg);
                if (!ok) return;
            }
            this.isGenerating = true;
            this.resultMessage = '';
            this.resultData = null;
            this.migrationSuccess = false;
            this.migrationOutput = '';
            // Phase 1 item 5: staged progress — poll the stage
            // endpoint while generation runs.
            this.generateStage = 'Starting…';
            const progressId = 'gen-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 8);
            const progressTimer = setInterval(() => {
                fetch('/laraslice/wizard/generate-progress?id=' + encodeURIComponent(progressId), { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(d => { if (d && d.label) this.generateStage = d.label; })
                    .catch(() => {});
            }, 800);

            fetch('/laraslice/wizard/generate', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    projectName: this.projectName,
                    namespace: this.namespace,
                    domain: this.domain,
                    description: this.description,
                    author: this.author,
                    uiFramework: this.uiFramework,
                    database: this.database,
                    includeAuth: this.includeAuth,
                    includeDatabase: this.includeDatabase,
                    includeApi: this.includeApi,
                    includeWorkflow: this.includeWorkflow,
                    workflow: this.includeWorkflow,
                    workflowConfig: this.includeWorkflow ? this.workflowConfig : null,
                    roles: this.selectedRolesForGeneration(),
                    fields: this.fieldsForGeneration(),
                    childTables: this.childTables.map(ct => ({
                        name: ct.name,
                        label: ct.label,
                        relation: ct.relation || 'hasMany',
                        fields: (ct.fields || []).filter(f => f.name && f.name.trim()).map(f => ({
                            name: f.name.trim(),
                            label: f.label ? f.label.trim() : undefined,
                            type: f.type || 'string',
                            required: !!f.required,
                            nullable: f.nullable !== undefined ? !!f.nullable : !f.required,
                            default: f.default || null
                        }))
                    })),
                    permissions: this.permissions,
                    ui: this.buildUiConfig(),
                    flutter: this.includeFlutter,
                    runMigration: this.autoMigrate,
                    progress_id: progressId
                })
            }).then(r => r.json()).then(d => {
                clearInterval(progressTimer);
                this.generateStage = '';
                this.isGenerating = false;
                if (d.success) {
                    this.resultMessage = d.message;
                    this.resultData = d;
                    this.migrationSuccess = !!d.migrated;
                    this.migrationOutput = d.migrationOutput || '';
                    this.loadSlices();
                } else {
                    this.resultMessage = 'Generation failed: ' + (d.message || 'Unknown error');
                }
            }).catch(e => {
                clearInterval(progressTimer);
                this.generateStage = '';
                this.isGenerating = false;
                this.resultMessage = 'Error: ' + e.message;
            });
        },
        runMigrationNow() {
            this.isMigrating = true;
            fetch('/laraslice/wizard/migrate', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                }
            }).then(r => r.json()).then(d => {
                this.isMigrating = false;
                if (d.success) {
                    this.migrationSuccess = true;
                    this.migrationOutput = d.output || d.message;
                } else {
                    alert('Migration failed: ' + (d.message || 'Unknown error'));
                }
            }).catch(e => {
                this.isMigrating = false;
                alert('Migration request error: ' + e.message);
            });
        },
        copilotOpen: false,
        copilotMessages: [
            {
                role: 'assistant',
                text: " Hi! I'm your LaraSlice AI Copilot. Ask me to build an entire solution like **Create HR complete solution** or **Build E-Commerce store**!",
                options: ['Create HR complete solution', 'Build E-Commerce store', 'Scaffold CRM pipeline']
            }
        ],
        copilotInput: '',
        copilotLoading: false,
        copilotStep: 1,
        copilotPlan: null,
        sendCopilotMessage(customText = null) {
            const text = customText || this.copilotInput;
            if (!text || text.trim() === '') return;
            this.copilotMessages.push({ role: 'user', text: text });
            if (!customText) this.copilotInput = '';
            this.copilotLoading = true;

            fetch('/laraslice/wizard/copilot/chat', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    message: text,
                    slice: this.selectedSlice ? this.selectedSlice.name : '',
                    step: this.copilotStep
                })
            })
            .then(res => res.json())
            .then(data => {
                this.copilotLoading = false;
                if (data.success) {
                    this.copilotStep = data.step || 1;
                    if (data.plan) this.copilotPlan = data.plan;
                    this.copilotMessages.push({
                        role: 'assistant',
                        text: data.reply,
                        options: data.options || [],
                        can_execute: data.can_execute || false,
                        plan: data.plan || null
                    });
                } else {
                    this.copilotMessages.push({
                        role: 'assistant',
                        text: ' ' + (data.message || 'Something went wrong.')
                    });
                }
            })
            .catch(err => {
                this.copilotLoading = false;
                this.copilotMessages.push({
                    role: 'assistant',
                    text: ' Connection error: ' + err.message
                });
            });
        },
        applyCopilotPlan(plan) {
            if (!plan) return;
            this.copilotLoading = true;
            fetch('/laraslice/wizard/batch-generate', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    slice: plan.slice,
                    tables: plan.tables,
                    migrate: true
                })
            })
            .then(res => res.json())
            .then(data => {
                this.copilotLoading = false;
                if (data.success) {
                    this.copilotPlan = null;
                    this.copilotMessages.push({
                        role: 'assistant',
                        text: ' ' + data.message
                    });
                    this.loadSlices();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(err => {
                this.copilotLoading = false;
                alert('Execution error: ' + err.message);
            });
        },

        toSnakeCase(str) {
            if (!str) return '';
            return str.replace(/([a-z])([A-Z])/g, '$1_$2')
                      .replace(/[\s\-]+/g, '_')
                      .toLowerCase()
                      .replace(/^[^a-z]+/, '')
                      .replace(/_+/g, '_');
        },

        toStudlyCase(str) {
            if (!str) return '';
            return str.replace(/[\_\-\s]+(.)?/g, (_, c) => c ? c.toUpperCase() : '')
                      .replace(/^(.)/, c => c.toUpperCase());
        },

        getSelectedUiSliceObj() {
            if (!this.portPlanData || !this.portPlanData.modules) return null;
            for (let m of this.portPlanData.modules) {
                if (m.slices) {
                    for (let s of m.slices) {
                        if (s.name === this.selectedUiSlice) {
                            return Object.assign({}, s, { moduleName: m.name });
                        }
                    }
                }
            }
            const first = this.portPlanData.modules[0]?.slices?.[0];
            return first ? Object.assign({}, first, { moduleName: this.portPlanData.modules[0].name }) : null;
        },

        getAllUiSlices() {
            let res = [];
            if (!this.portPlanData || !this.portPlanData.modules) return res;
            const q = (this.uiSliceSearch || '').toLowerCase().trim();
            for (let m of this.portPlanData.modules) {
                if (m.slices) {
                    for (let s of m.slices) {
                        if (!q || s.name.toLowerCase().includes(q) || (m.name && m.name.toLowerCase().includes(q)) || (s.root_table && s.root_table.toLowerCase().includes(q))) {
                            res.push(Object.assign({}, s, { moduleName: m.name }));
                        }
                    }
                }
            }
            return res;
        },

        selectPortPreset(val) {
            this.portPreset = val;
            // Changing the preset only prefills the fields and clears stale plan data.
            // The developer clicks Analyze explicitly — no auto-fire.
            this.portPlanData = null;
            this.portPlanJsonText = '';
            this.portInspectionData = null;
            this.portError = '';
            if (val === 'erp') {
                this.portDomain = 'ERP';
            } else if (val === 'adjudication') {
                this.portDomain = 'Legal';
            } else if (val === 'custom') {
                this.portSourcePath = '';
                this.portDomain = 'Core';
            }
        },

        moveSidebarGroup(gIdx, direction) {
            const groups = this.portPlanData?.sidebar_preview?.groups;
            if (!groups || gIdx < 0 || gIdx >= groups.length) return;
            const newIdx = gIdx + direction;
            if (newIdx < 0 || newIdx >= groups.length) return;
            const [moved] = groups.splice(gIdx, 1);
            groups.splice(newIdx, 0, moved);
        },

        fetchPortPlan() {
            this.portInspecting = true;
            fetch('/laraslice/wizard/port-plan', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf()
                },
                body: JSON.stringify({
                    preset: this.portPreset,
                    source: this.portSourcePath,
                    domain: this.portDomain,
                    plan_json: this.portPreset === 'json' ? this.portPlanJsonText : ''
                })
            })
            .then(async (r) => {
                const text = await r.text();
                let res;
                try {
                    res = JSON.parse(text);
                } catch (parseErr) {
                    throw new Error(`Server returned non-JSON response (${r.status} ${r.statusText}): ${text.substring(0, 250)}`);
                }
                if (!r.ok && !res.message) {
                    throw new Error(`Server error ${r.status}: ${text.substring(0, 250)}`);
                }
                return res;
            })
            .then(res => {
                this.portInspecting = false;
                if (res.success && res.plan) {
                    this.portPlanData = res.plan;
                    this.portPlanJsonText = JSON.stringify(res.plan, null, 2);
                    if (res.inspection) this.portInspectionData = res.inspection;
                    if (!this.selectedUiSlice && res.plan.modules && res.plan.modules[0] && res.plan.modules[0].slices && res.plan.modules[0].slices[0]) {
                        this.selectedUiSlice = res.plan.modules[0].slices[0].name;
                    }
                } else {
                    alert('Plan generation failed: ' + (res.message || 'Unknown error'));
                }
            })
            .catch(e => {
                this.portInspecting = false;
                alert('Plan generation error: ' + e.message);
            });
        },

        downloadPlanJson() {
            if (!this.portPlanJsonText) return;
            const blob = new Blob([this.portPlanJsonText], { type: 'application/json' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `porting-architecture-plan-${(this.portDomain || 'app').toLowerCase()}.json`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        },

        executePortPlan() {
            if (!this.portPlanData && !this.portPlanJsonText) {
                alert('Please inspect the project or load an architecture plan first.');
                return;
            }
            this.portExecuting = true;
            this.portActiveTab = 'log';
            this.portExecutionLogs = [
                `[${new Date().toLocaleTimeString()}] Initializing LaraSlice VSA Porting Engine...`,
                `[${new Date().toLocaleTimeString()}] Target Domain: ${this.portDomain}`,
                `[${new Date().toLocaleTimeString()}] Mode: Canonical Enterprise Business Aggregates`,
                `[${new Date().toLocaleTimeString()}] Multi-tenancy: ${this.portPlanData?.summary?.multi_tenancy?.enabled ? 'Enabled (' + this.portPlanData.summary.multi_tenancy.tenant_key + ')' : 'Disabled'}`,
                `[${new Date().toLocaleTimeString()}] Scaffolding ${this.portPlanData?.modules?.length || 0} Modules and ${this.portPlanData?.summary?.total_canonical_slices || 0} Canonical Slices...`
            ];

            let planPayload = this.portPlanData;
            try {
                if (this.portPlanJsonText) {
                    planPayload = JSON.parse(this.portPlanJsonText);
                }
            } catch (e) {}

            fetch('/laraslice/wizard/port-execute', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': lsWizardCsrf()
                },
                body: JSON.stringify({
                    plan: planPayload,
                    source: this.portSourcePath,
                    domain: this.portDomain,
                    import_data: this.portImportData,
                    with_files: this.portWithFiles
                })
            })
            .then(async (r) => {
                const text = await r.text();
                let res;
                try {
                    res = JSON.parse(text);
                } catch (parseErr) {
                    throw new Error(`Server returned non-JSON response (${r.status} ${r.statusText}): ${text.substring(0, 250)}`);
                }
                if (!r.ok && !res.message) {
                    throw new Error(`Server error ${r.status}: ${text.substring(0, 250)}`);
                }
                return res;
            })
            .then(res => {
                this.portExecuting = false;
                if (res.success) {
                    this.portExecutionLogs.push(`[${new Date().toLocaleTimeString()}]  Slices and Child Tables successfully created.`);
                    this.portExecutionLogs.push(`[${new Date().toLocaleTimeString()}]  Database migrations executed.`);
                    if (res.result?.data_import) {
                        const imp = res.result.data_import;
                        this.portExecutionLogs.push(`[${new Date().toLocaleTimeString()}]  ETL Data Stream: ${imp.total_rows_imported || 0} records streamed across ${imp.tables_imported || 0} tables.`);
                    }
                    this.portExecutionLogs.push(`[${new Date().toLocaleTimeString()}]  100% Usable Porting Completed Successfully!`);
                    this.loadSlices();
                    setTimeout(() => {
                        this.showToast('Porting completed successfully! Slices loaded into Studio.');
                    }, 1000);
                } else {
                    this.portExecutionLogs.push(`[${new Date().toLocaleTimeString()}]  Error: ${res.message || 'Execution failed'}`);
                    alert('Porting execution error: ' + (res.message || 'Unknown error'));
                }
            })
            .catch(e => {
                this.portExecuting = false;
                this.portExecutionLogs.push(`[${new Date().toLocaleTimeString()}]  Network Error: ${e.message}`);
                alert('Port execution error: ' + e.message);
            });
        },

        convertModulesToStudioSlices(modules) {
            const out = [];
            if (!Array.isArray(modules)) return out;
            for (let m of modules) {
                const modName = m.name || 'Core';
                if (!Array.isArray(m.slices)) continue;
                for (let s of m.slices) {
                    const sName = s.name;
                    const sHandle = s.handle || this.toSnakeCase(sName);
                    const rootTable = s.root_table || this.toSnakeCase(sName);
                    const rootModelHandle = this.toSnakeCase(rootTable.replace(/s$/, ''));
                    
                    const models = [];
                    const relations = [];
                    
                    if (Array.isArray(s.child_tables)) {
                        for (let ct of s.child_tables) {
                            const cTable = typeof ct === 'string' ? ct : ct.table;
                            const cModel = (typeof ct === 'object' && ct.model) ? ct.model : this.toStudlyCase(cTable.replace(/s$/, ''));
                            const cHandle = this.toSnakeCase(cModel);
                            const fk = rootModelHandle + '_id';
                            models.push({
                                name: cModel,
                                handle: cHandle,
                                table: cTable,
                                root: false,
                                timestamps: true,
                                soft_deletes: false,
                                description: `Child entity of ${sName}`,
                                fields: [
                                    { handle: 'id', label: 'ID', type: 'integer', input_type: 'number', required: true, nullable: false, width: 25 },
                                    { handle: fk, label: this.toStudlyCase(fk), type: 'integer', input_type: 'select', required: true, nullable: false, width: 50 },
                                    { handle: 'name', label: 'Name', type: 'string', input_type: 'text', required: false, nullable: true, width: 50 }
                                ],
                                relations: [{ name: rootModelHandle, type: 'belongsTo', model: rootModelHandle, foreign_key: fk }]
                            });
                            relations.push({ type: 'hasMany', source: rootTable, target: cTable, source_model: rootModelHandle, target_model: cHandle, foreign_key: fk });
                        }
                    }
                    
                    models.unshift({
                        name: this.toStudlyCase(rootModelHandle),
                        handle: rootModelHandle,
                        table: rootTable,
                        root: true,
                        timestamps: true,
                        soft_deletes: true,
                        description: `Primary aggregate root for ${sName}`,
                        fields: [
                            { handle: 'id', label: 'ID', type: 'integer', input_type: 'number', required: true, nullable: false, width: 25 },
                            { handle: 'name', label: 'Name', type: 'string', input_type: 'text', required: true, nullable: false, width: 50 },
                            { handle: 'status', label: 'Status', type: 'string', input_type: 'select', required: false, nullable: true, width: 50 }
                        ],
                        relations: relations.map(r => ({ name: r.target, type: 'hasMany', model: r.target_model, foreign_key: r.foreign_key }))
                    });
                    
                    let uiConfig = null;
                    if (s.ui) {
                        uiConfig = JSON.parse(JSON.stringify(s.ui));
                    } else if (s.pages) {
                        let uiCols = [];
                        if (s.pages.index && Array.isArray(s.pages.index.columns)) {
                            uiCols = s.pages.index.columns.map(c => ({
                                handle: c.field || c.key,
                                label: c.label || this.toStudlyCase(c.field || c.key),
                                type: c.type || 'text',
                                formatter: c.type || 'text',
                                sortable: c.sortable !== false,
                                searchable: true
                            }));
                        }
                        let quickFilters = [];
                        if (s.pages.index?.filter_bar?.filters) {
                            quickFilters = s.pages.index.filter_bar.filters.map(f => ({
                                field: f.name || f.field || 'status',
                                handle: f.name || f.field || 'status',
                                label: f.label || 'Status',
                                type: 'select',
                                searchable: true,
                                is_searchable: true
                            }));
                        }
                        let sections = [];
                        if (s.pages.forms?.create?.sections) {
                            sections = s.pages.forms.create.sections.map(sec => ({
                                name: sec.name || 'General Information',
                                grid: sec.columns || 2,
                                columns: sec.columns || 2,
                                fields: (sec.fields || []).map(f => {
                                    const h = typeof f === 'string' ? f : (f.handle || f.name);
                                    return {
                                        handle: h,
                                        span: 1,
                                        searchable: (typeof f === 'object' && f.searchable !== undefined) ? f.searchable : (h.endsWith('_id') || h.includes('status'))
                                    };
                                })
                            }));
                        }
                        uiConfig = {
                            presentation: { create: 'drawer', edit: 'drawer' },
                            directory: {
                                presentation: 'table',
                                columns: uiCols.length ? uiCols : (models[0]?.fields?.map(f => ({ handle: f.handle, label: f.label, type: 'text', sortable: true })) || []),
                                quick_filters: quickFilters,
                                sidebar_filters: []
                            },
                            forms: {
                                mode: s.pages.forms?.presentation || 'drawer',
                                sections: sections
                            }
                        };
                    }

                    const bp = {
                        schema_version: 1,
                        name: sName,
                        handle: sHandle,
                        domain: this.portDomain || 'ERP',
                        module: modName,
                        description: `Canonical ${sName} slice in ${modName}`,
                        permissions: s.permissions || [`${sHandle}.view`, `${sHandle}.create`, `${sHandle}.edit`, `${sHandle}.delete`],
                        workflow: s.workflow || null,
                        roles: [],
                        navigation: {
                            label: sName,
                            icon: s.icon || 'briefcase',
                            group: modName,
                            route: `erp/${this.toSnakeCase(modName)}/${sHandle}`
                        },
                        ui: uiConfig,
                        pages: s.pages || null,
                        models: models
                    };
                    
                    out.push({
                        name: sName,
                        handle: sHandle,
                        domain: this.portDomain || 'ERP',
                        module: modName,
                        blueprint: bp,
                        allRelations: relations,
                        source: ''
                    });
                }
            }
            return out;
        },

        loadPortedToStudio() {
            let targetSlices = null;
            if (this.portPlanData && Array.isArray(this.portPlanData.studio_slices) && this.portPlanData.studio_slices.length > 0) {
                targetSlices = this.portPlanData.studio_slices;
            } else if (this.portInspectionData && Array.isArray(this.portInspectionData.studio_slices) && this.portInspectionData.studio_slices.length > 0) {
                targetSlices = this.portInspectionData.studio_slices;
            } else if (this.portPlanData && Array.isArray(this.portPlanData.modules)) {
                targetSlices = this.convertModulesToStudioSlices(this.portPlanData.modules);
            }

            if (!targetSlices || !targetSlices.length) {
                alert('Please inspect the project schema or load an architecture plan first.');
                return;
            }

            try {
                sessionStorage.setItem('laraslice_studio_slices', JSON.stringify(targetSlices));
                sessionStorage.setItem('laraslice_active_slice_idx', '0');
            } catch(e) {}

            window.location.href = lsWizardRoute('blueprint', '/laraslice/wizard/blueprint') + '?load_port=1';
        }
    };
}
        const state = __rawWizard();
        if (initialTabOverride) { state.mainTab = initialTabOverride; }
        return state;
    }
    window.larasliceWizard = buildWizardFactory;
})();
