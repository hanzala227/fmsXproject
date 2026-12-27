<div x-data="addNewModal()" 
     x-show="isOpen" 
     style="display: none;" 
     class="modal-overlay partner-quick-modal">

    <style>
        .partner-quick-modal .partner-quick-container { max-width: 760px; }
        .partner-quick-modal .partner-modal-heading { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
        .partner-quick-modal .partner-modal-title { font-size: 14px; font-weight: 700; color: #0f172a; line-height: 1.2; }
        .partner-quick-modal .partner-modal-subtitle { font-size: 10px; font-weight: 500; color: #64748b; line-height: 1.2; }
        .partner-quick-modal .partner-modal-close { background: transparent; border: none; color: #64748b; font-size: 20px; line-height: 1; cursor: pointer; padding: 0 2px; }
        .partner-quick-modal .partner-modal-close:hover { color: #0f172a; }
        .partner-quick-modal .partner-modal-body { padding: 14px 16px; max-height: 72vh; overflow-y: auto; background: #fff; }
        .partner-quick-modal .partner-section-title { display: flex; align-items: center; gap: 6px; font-size: 10px; font-weight: 700; color: #3b82f6; text-transform: uppercase; letter-spacing: .5px; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; margin: 2px 0 8px; }
        .partner-quick-modal .partner-section-title i { font-size: 10px; }
        .partner-quick-modal .partner-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 12px; margin-bottom: 12px; }
        .partner-quick-modal .partner-field { display: block; margin: 0; min-height: 0; min-width: 0; }
        .partner-quick-modal .partner-field label { display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px; line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .partner-quick-modal .partner-field .req { color: #ef4444; }
        .partner-quick-modal .partner-field .form-control-gf { width: 100%; height: 26px; min-height: 26px; font-size: 11px; }
        .partner-quick-modal .partner-field textarea.form-control-gf { height: auto; min-height: 54px; padding: 5px 7px; line-height: 1.35; }
        .partner-quick-modal .partner-field.full { grid-column: 1 / -1; }
        .partner-quick-modal .partner-error { display: flex; align-items: flex-start; gap: 6px; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-size: 10px; line-height: 1.4; padding: 7px 9px; border-radius: 3px; margin-top: 2px; }
        .partner-quick-modal .partner-error i { margin-top: 1px; }
        .partner-quick-modal .partner-modal-footer { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 16px; background: #f8fafc; border-top: 1px solid #e2e8f0; }
        .partner-quick-modal .partner-required-note { font-size: 10px; color: #64748b; }
        .partner-quick-modal .partner-required-note .req { color: #ef4444; }
        .partner-quick-modal .partner-footer-actions { display: flex; align-items: center; gap: 6px; }
        @media (max-width: 640px) {
            .partner-quick-modal .partner-grid { grid-template-columns: 1fr; }
            .partner-quick-modal .partner-field.full { grid-column: auto; }
            .partner-quick-modal .partner-modal-footer { flex-direction: column; align-items: stretch; }
            .partner-quick-modal .partner-footer-actions { justify-content: flex-end; }
        }
    </style>
    
    <div class="modal-container partner-quick-container" @click.away="closeModal()">
        <div class="modal-header partner-modal-header">
            <div class="partner-modal-heading">
                <span class="partner-modal-title" x-text="title">Add New Customer</span>
                <span class="partner-modal-subtitle" x-text="mode === 'edit' ? 'Update the customer information below.' : 'Fill in the customer information below.'"></span>
            </div>
            <button type="button" class="partner-modal-close" @click="closeModal()" aria-label="Close">&times;</button>
        </div>
        
        <form @submit.prevent="submitForm">
            <div class="modal-body partner-modal-body">
                
                <!-- Customer Fields -->
                <template x-if="module === 'trade-partner'">
                    <div>
                        <div class="partner-section-title"><i class="fa fa-id-card"></i> Basic Information</div>
                        <div class="partner-grid">
                            <div class="partner-field">
                                <label>Type <span class="req">*</span></label>
                                <select x-model="formData.type" class="form-control-gf" required>
                                    <option value="AC">AIR CARRIER</option>
                                    <option value="BK">BANK</option>
                                    <option value="BW">BOOKING WINDOW</option>
                                    <option value="CF">CFS</option>
                                    <option value="CN">CONSIGNEE</option>
                                    <option value="CS">CUSTOMER</option>
                                    <option value="CB">CUSTOMS BROKER</option>
                                    <option value="CY">CY</option>
                                    <option value="EM">EMPLOYEE</option>
                                    <option value="FB">FBA WAREHOUSE</option>
                                    <option value="FR">FORWARDER</option>
                                    <option value="GV">GOVERNMENT</option>
                                    <option value="MF">MANUFACTURER</option>
                                    <option value="CR">OCEAN CARRIER</option>
                                    <option value="OE">OFFICE EXPENSE</option>
                                    <option value="OT">OTHERS</option>
                                    <option value="PR">OVERSEA AGENT</option>
                                    <option value="RL">RAIL COMPANY</option>
                                    <option value="RC">RAMP LOCATION</option>
                                    <option value="KS">SHIPPER (KNOWN)</option>
                                    <option value="SH">SHIPPER (UNKNOWN)</option>
                                    <option value="TM">TERMINAL</option>
                                    <option value="TK">TRUCKER</option>
                                    <option value="VR">VENDOR</option>
                                    <option value="WH">WAREHOUSE</option>
                                </select>
                            </div>
                            <div class="partner-field">
                                <label>Code</label>
                                <input type="text" x-model="formData.code" class="form-control-gf" placeholder="Auto-generated" disabled>
                            </div>
                            <div class="partner-field">
                                <label>Name <span class="req">*</span></label>
                                <input type="text" x-model="formData.name" class="form-control-gf" placeholder="Enter customer name" required>
                            </div>
                            <div class="partner-field">
                                <label>Alias</label>
                                <input type="text" x-model="formData.alias" class="form-control-gf" placeholder="Short name">
                            </div>
                            <div class="partner-field">
                                <label>Local Name</label>
                                <input type="text" x-model="formData.local_name" class="form-control-gf" placeholder="Name in local language">
                            </div>
                            <div class="partner-field">
                                <label>Status</label>
                                <select x-model="formData.status" class="form-control-gf">
                                    <option value="BUSINESS">BUSINESS</option>
                                    <option value="PRE_BUSINESS">PRE BUSINESS</option>
                                    <option value="INACTIVE">INACTIVE</option>
                                </select>
                            </div>
                        </div>

                        <div class="partner-section-title"><i class="fa fa-map-marker"></i> Address</div>
                        <div class="partner-grid">
                            <div class="partner-field full">
                                <label>Local Address</label>
                                <textarea x-model="formData.local_address" class="form-control-gf" rows="2" placeholder="Street, area, city"></textarea>
                            </div>
                            <div class="partner-field">
                                <label>City</label>
                                <input type="text" x-model="formData.city" class="form-control-gf" placeholder="City">
                            </div>
                            <div class="partner-field">
                                <label>State</label>
                                <input type="text" x-model="formData.state" class="form-control-gf" placeholder="State">
                            </div>
                            <div class="partner-field">
                                <label>Zip Code</label>
                                <input type="text" x-model="formData.zip_code" class="form-control-gf" placeholder="Zip code">
                            </div>
                            <div class="partner-field">
                                <label>Country</label>
                                <select x-model="formData.country_id" class="form-control-gf">
                                    <option value="">Select country...</option>
                                    <template x-for="country in countries" :key="country.id">
                                        <option :value="country.id" x-text="country.name"></option>
                                    </template>
                                </select>
                            </div>
                        </div>

                        <div class="partner-section-title"><i class="fa fa-phone"></i> Contact</div>
                        <div class="partner-grid">
                            <div class="partner-field">
                                <label>Phone</label>
                                <input type="text" x-model="formData.phone" class="form-control-gf" placeholder="Phone number">
                            </div>
                            <div class="partner-field">
                                <label>Fax</label>
                                <input type="text" x-model="formData.fax" class="form-control-gf" placeholder="Fax number">
                            </div>
                            <div class="partner-field">
                                <label>Email</label>
                                <input type="email" x-model="formData.email" class="form-control-gf" placeholder="email@example.com">
                            </div>
                            <div class="partner-field">
                                <label>URL</label>
                                <input type="text" x-model="formData.url" class="form-control-gf" placeholder="www.example.com">
                            </div>
                        </div>

                        <div class="partner-section-title"><i class="fa fa-credit-card"></i> Financial</div>
                        <div class="partner-grid">
                            <div class="partner-field">
                                <label>Tax ID / USCI No.</label>
                                <input type="text" x-model="formData.tax_id" class="form-control-gf" placeholder="Tax ID">
                            </div>
                            <div class="partner-field">
                                <label>Credit Term Days</label>
                                <input type="number" min="0" step="1" x-model.number="formData.credit_term_days" class="form-control-gf" placeholder="0">
                            </div>
                            <div class="partner-field">
                                <label>Credit Limit</label>
                                <input type="number" min="0" step="0.01" x-model.number="formData.credit_limit" class="form-control-gf" placeholder="0.00">
                            </div>
                            <div class="partner-field full">
                                <label>Remark</label>
                                <textarea x-model="formData.remark" class="form-control-gf" rows="2" placeholder="Internal note"></textarea>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Port Fields -->
                <template x-if="module === 'port'">
                    <div>
                        <div class="partner-section-title"><i class="fa fa-anchor"></i> Port Information</div>
                        <div class="partner-grid">
                            <div class="partner-field">
                                <label>Port Name <span class="req">*</span></label>
                                <input type="text" x-model="formData.name" class="form-control-gf" required>
                            </div>
                            <div class="partner-field">
                                <label>Port Code</label>
                                <input type="text" x-model="formData.code" class="form-control-gf">
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Vessel Fields -->
                <template x-if="module === 'vessel'">
                    <div>
                        <div class="partner-section-title"><i class="fa fa-ship"></i> Vessel Information</div>
                        <div class="partner-grid">
                            <div class="partner-field">
                                <label>Vessel Name <span class="req">*</span></label>
                                <input type="text" x-model="formData.name" class="form-control-gf" required>
                            </div>
                            <div class="partner-field">
                                <label>IMO / Call Sign</label>
                                <input type="text" x-model="formData.imo" class="form-control-gf">
                            </div>
                        </div>
                    </div>
                </template>
                
                <div x-show="errorMessage" x-cloak class="partner-error">
                    <i class="fa fa-exclamation-circle"></i>
                    <span x-text="errorMessage"></span>
                </div>
            </div>
            
            <div class="modal-footer partner-modal-footer">
                <span class="partner-required-note"><span class="req">*</span> Required field</span>
                <div class="partner-footer-actions">
                    <button type="button" @click="closeModal()" class="btn-default-gf">Cancel</button>
                    <button type="submit" class="btn-freightx" :disabled="isLoading">
                        <i class="fa" :class="isLoading ? 'fa-spinner fa-spin' : 'fa-save'"></i>
                        <span x-text="isLoading ? 'Saving...' : (mode === 'edit' ? 'Save Changes' : 'Save Customer')"></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
window.dynamicOptions = window.dynamicOptions || {};

function addNewModal() {
    return {
        isOpen: false,
        module: '',
        targetModel: '',
        targetSelect: '',
        title: '',
        mode: 'add',
        editId: null,
        isLoading: false,
        errorMessage: '',
        countries: [],
        formData: {},
        
        init() {
            this.loadCountries();

            window.addEventListener('open-add-new-modal', (e) => {
                this.module = e.detail.module;
                this.targetModel = e.detail.targetModel;
                this.targetSelect = e.detail.targetSelect;
                this.mode = 'add';
                this.editId = null;
                this.title = 'Add New ' + (this.module === 'trade-partner' ? 'Customer' : this.module.replace('-', ' ').replace(/\b\w/g, l => l.toUpperCase()));
                this.formData = this.blankPartner(e.detail.defaultType || this.inferType(e.detail.targetSelect));
                this.errorMessage = '';
                this.isOpen = true;
                
                // Initialize default arrays
                if (!window.dynamicOptions[this.module]) {
                    window.dynamicOptions[this.module] = [];
                }
            });

            window.addEventListener('open-partner-modal', async (e) => {
                this.module = 'trade-partner';
                this.targetModel = e.detail.targetModel || '';
                this.targetSelect = e.detail.targetSelect || '';
                this.mode = e.detail.mode || 'add';
                this.editId = null;
                this.errorMessage = '';
                this.formData = this.blankPartner(e.detail.defaultType || this.inferType(this.targetSelect));
                this.title = 'Add New Customer';
                this.isOpen = true;

                if (!window.dynamicOptions[this.module]) {
                    window.dynamicOptions[this.module] = [];
                }

                if (this.mode === 'edit' && e.detail.id) {
                    this.editId = e.detail.id;
                    this.title = 'Edit Customer';
                    try {
                        const resp = await fetch(`/api/trade-partners/${this.editId}/quick`, {
                            headers: { 'Accept': 'application/json' }
                        });
                        const json = await resp.json();
                        if (json.success && json.data) {
                            this.formData = Object.assign(this.blankPartner(json.data.type || 'CS'), json.data);
                        }
                    } catch (err) {
                        this.errorMessage = 'Could not load customer details.';
                    }
                }
            });
        },

        blankPartner(type) {
            return {
                type: type || 'CS',
                status: 'BUSINESS',
                code: '',
                name: '',
                alias: '',
                local_name: '',
                local_address: '',
                city: '',
                state: '',
                zip_code: '',
                country_id: '',
                phone: '',
                fax: '',
                email: '',
                url: '',
                tax_id: '',
                imo: '',
                credit_term_days: 0,
                credit_limit: 0,
                remark: ''
            };
        },

        inferType(targetSelect) {
            const n = String(targetSelect || '').toLowerCase();
            if (n.indexOf('consignee') !== -1 || n.indexOf('notify') !== -1) return 'CN';
            if (n.indexOf('shipper') !== -1) return 'SH';
            if (n.indexOf('carrier') !== -1) return 'CR';
            if (n.indexOf('agent') !== -1 || n.indexOf('loader') !== -1) return 'PR';
            if (n.indexOf('trucker') !== -1) return 'TK';
            if (n.indexOf('vendor') !== -1) return 'VR';
            if (n.indexOf('warehouse') !== -1) return 'WH';
            return 'CS';
        },

        loadCountries() {
            if (window.__partnerCountries) {
                this.countries = window.__partnerCountries;
                return;
            }
            fetch('/api/dropdown-options/countries', { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(json => {
                    if (json && Array.isArray(json.data)) {
                        window.__partnerCountries = json.data;
                        this.countries = json.data;
                    }
                })
                .catch(() => {});
        },
        
        closeModal() {
            this.isOpen = false;
        },
        
        async submitForm() {
            this.isLoading = true;
            this.errorMessage = '';
            
            let endpoint = '';
            let method = 'POST';
            if (this.module === 'trade-partner') {
                endpoint = this.mode === 'edit' && this.editId
                    ? `/api/trade-partners/${this.editId}/quick`
                    : '/api/trade-partners/quick';
                if (this.mode === 'edit' && this.editId) method = 'PUT';
            } else if (this.module === 'port') {
                endpoint = '/api/ports';
            } else if (this.module === 'vessel') {
                endpoint = '/api/vessels';
            }
            
            try {
                // Ensure CSRF token is sent
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

                const payload = Object.assign({}, this.formData);
                if (payload.country_id === '') payload.country_id = null;
                if (payload.credit_term_days === '' || payload.credit_term_days === null) payload.credit_term_days = 0;
                if (payload.credit_limit === '' || payload.credit_limit === null) payload.credit_limit = 0;
                
                const response = await fetch(endpoint, {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken || ''
                    },
                    body: JSON.stringify(payload)
                });
                
                const data = await response.json();
                
                if (response.ok) {
                    // It should return the new record ID and Name
                    const newId = data.id || (data.record && data.record.id);
                    const newName = data.name || (data.record && data.record.name);
                    
                    if (newId) {
                        // Add to dynamic options so the select shows it
                        if (!window.dynamicOptions[this.module]) window.dynamicOptions[this.module] = [];
                        if (!window.dynamicOptions[this.module].some(o => String(o.id) === String(newId))) {
                            window.dynamicOptions[this.module].push({ id: newId, name: newName });
                        }
                        
                        // Try to update x-model directly if it's accessible via window/eval (tricky but we can trigger a custom event back)
                        window.dispatchEvent(new CustomEvent('new-record-created', {
                            detail: {
                                module: this.module,
                                model: this.targetModel,
                                selectName: this.targetSelect,
                                id: newId,
                                name: newName
                            }
                        }));
                        
                        // Auto update the specific select element if needed
                        setTimeout(() => {
                            const selectEl = document.querySelector(`select[name="${this.targetSelect}"]`);
                            if (selectEl) {
                                let option = Array.from(selectEl.options).find(o => String(o.value) === String(newId));
                                if (!option && newName) {
                                    option = document.createElement('option');
                                    option.value = newId;
                                    selectEl.appendChild(option);
                                }
                                if (option) option.textContent = newName || option.textContent;
                                selectEl.value = newId;
                                selectEl.dispatchEvent(new Event('change'));
                            }
                        }, 50);
                    }
                    
                    this.closeModal();
                } else if (response.status === 422 && data.errors) {
                    this.errorMessage = Object.values(data.errors).flat()[0] || 'Please check the form and try again.';
                } else {
                    this.errorMessage = data.message || 'An error occurred during save.';
                }
            } catch (err) {
                console.error(err);
                this.errorMessage = 'Network error. Please try again.';
            } finally {
                this.isLoading = false;
            }
        }
    }
}
</script>
