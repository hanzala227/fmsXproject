@extends('super-admin.layout')

@section('content')
<div style="padding: 24px; max-width: 1520px; margin: 0 auto;" x-data="hblAlignmentManager()" x-init="init()">
    {{-- Page Header --}}
    <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 20px; flex-wrap: wrap;">
        <div>
            <h1 style="margin: 0; font-size: 18px; font-weight: 600; color: #0f172a; line-height: 1.3;">
                HBL Print Alignment
            </h1>
            <p style="margin: 4px 0 0; font-size: 13px; font-weight: 400; color: #64748b;">
                Calibrate stationery printer offsets, scale, and per-field positioning per carrier template.
            </p>
        </div>
        <button type="button" @click="openNew()"
                style="height: 36px; padding: 0 16px; font-size: 13px; font-weight: 500; background: #405189; color: #ffffff; border: 1px solid #364574; border-radius: 8px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
            <i class="fa fa-plus" style="font-size: 12px;"></i>
            <span>New preset</span>
        </button>
    </div>

    {{-- Split Workspace: Presets List (Left) + Live HBL Document Preview (Right) --}}
    <div style="display: grid; grid-template-columns: minmax(380px, 5fr) minmax(480px, 7fr); gap: 20px; align-items: start;">
        {{-- Left Card: Saved Presets --}}
        <div style="background: #ffffff; border: 1px solid rgba(15, 23, 42, 0.08); border-radius: 12px; overflow: hidden;">
            <div style="padding: 16px 20px; border-bottom: 1px solid rgba(15, 23, 42, 0.08); display: flex; align-items: center; justify-content: space-between;">
                <span style="font-size: 13px; font-weight: 500; color: #0f172a;">Saved presets</span>
                <span style="font-size: 12px; font-variant-numeric: tabular-nums; color: #64748b;" x-text="presets.length + (presets.length === 1 ? ' preset' : ' presets')"></span>
            </div>

            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 1px solid rgba(15, 23, 42, 0.08); text-align: left; color: #64748b; font-weight: 500;">
                            <th style="padding: 10px 16px;">Preset</th>
                            <th style="padding: 10px 12px;">Template</th>
                            <th style="padding: 10px 12px; text-align: right;">Offset X / Y</th>
                            <th style="padding: 10px 12px; text-align: right;">Scale</th>
                            <th style="padding: 10px 16px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-if="presets.length === 0">
                            <tr>
                                <td colspan="5" style="padding: 32px 20px; text-align: center; color: #64748b; font-size: 13px;">
                                    No alignment presets saved yet. Click New preset to create one.
                                </td>
                            </tr>
                        </template>
                        <template x-for="preset in presets" :key="preset.id">
                            <tr @click="selectPreset(preset)"
                                :style="selectedId === preset.id ? 'background: #f8fafc; box-shadow: inset 3px 0 0 #405189;' : 'background: #ffffff;'"
                                style="border-bottom: 1px solid rgba(15, 23, 42, 0.06); cursor: pointer; transition: background-color 0.12s ease;">
                                <td style="padding: 12px 16px; vertical-align: middle;">
                                    <div style="font-weight: 500; color: #0f172a;" x-text="preset.preset_name"></div>
                                    <div style="margin-top: 2px; display: flex; align-items: center; gap: 8px; font-size: 11px; color: #64748b;">
                                        <span x-text="companyName(preset.company_id)"></span>
                                        <span x-show="preset.is_default" style="display: inline-flex; align-items: center; gap: 4px; color: #0f766e;">
                                            <span style="width: 6px; height: 6px; border-radius: 50%; background: #0f766e; display: inline-block;"></span>
                                            Default
                                        </span>
                                        <span x-show="fieldOverrideCount(preset) > 0"
                                              style="font-variant-numeric: tabular-nums; color: #475569;"
                                              x-text="fieldOverrideCount(preset) + ' fields'"></span>
                                    </div>
                                </td>
                                <td style="padding: 12px; color: #475569; vertical-align: middle;" x-text="templateLabel(preset.template_key)"></td>
                                <td style="padding: 12px; text-align: right; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-variant-numeric: tabular-nums; color: #334155; vertical-align: middle;"
                                    x-text="formatMm(preset.offset_x_mm) + ' / ' + formatMm(preset.offset_y_mm)"></td>
                                <td style="padding: 12px; text-align: right; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-variant-numeric: tabular-nums; color: #334155; vertical-align: middle;"
                                    x-text="Number(preset.scale_pct).toFixed(1) + '%'"></td>
                                <td style="padding: 12px 16px; text-align: right; vertical-align: middle; white-space: nowrap;" @click.stop>
                                    <button type="button" @click="openEdit(preset)" title="Edit preset"
                                            style="height: 28px; padding: 0 10px; font-size: 12px; font-weight: 500; background: #ffffff; color: #334155; border: 1px solid #cbd5e1; border-radius: 6px; cursor: pointer; margin-right: 4px;">
                                        Edit
                                    </button>
                                    <button type="button" @click="deletePreset(preset)" title="Delete preset"
                                            style="height: 28px; width: 28px; font-size: 12px; background: #ffffff; color: #64748b; border: 1px solid #e2e8f0; border-radius: 6px; cursor: pointer;">
                                        <i class="fa fa-trash-o"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- Usage Guide --}}
            <div style="padding: 16px 20px; background: #f8fafc; border-top: 1px solid rgba(15, 23, 42, 0.08);">
                <div style="font-size: 12px; font-weight: 500; color: #0f172a; margin-bottom: 8px;">How presets apply on Admin panel HBL Print</div>
                <div style="display: flex; flex-direction: column; gap: 6px; font-size: 12px; color: #475569; line-height: 1.45;">
                    <div>1. Save a preset for a carrier template with <strong>Default</strong> checked (Global or for a specific company).</div>
                    <div>2. When any user opens <strong>Ocean Export &rarr; HBL Print</strong>, the default preset auto-loads and shifts the page, scale, and field positions.</div>
                    <div>3. Company-specific defaults automatically override Global presets, and users can also switch desks from the <strong>Desk</strong> dropdown.</div>
                </div>
            </div>
        </div>

        {{-- Right Card: Live HBL Document Preview --}}
        <div style="background: #ffffff; border: 1px solid rgba(15, 23, 42, 0.08); border-radius: 12px; overflow: hidden;">
            <div style="padding: 16px 20px; border-bottom: 1px solid rgba(15, 23, 42, 0.08); display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                <div>
                    <div style="font-size: 13px; font-weight: 500; color: #0f172a;" x-text="activePreviewTitle()"></div>
                    <div style="margin-top: 2px; font-size: 12px; color: #64748b;" x-text="templateLabel(activeTemplate)"></div>
                </div>
                <div style="display: flex; align-items: center; gap: 12px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-variant-numeric: tabular-nums; font-size: 12px; color: #334155;">
                    <span>X <strong style="font-weight: 500; color: #0f172a;" x-text="formatMm(liveOffsetX)"></strong></span>
                    <span>Y <strong style="font-weight: 500; color: #0f172a;" x-text="formatMm(liveOffsetY)"></strong></span>
                    <span>Scale <strong style="font-weight: 500; color: #0f172a;" x-text="Number(liveScale).toFixed(1) + '%'"></strong></span>
                </div>
            </div>

            <div style="background: #eef2f6; padding: 20px; display: flex; justify-content: center; overflow: auto;">
                @if($latestShipmentId)
                    <div style="width: 100%; max-width: 760px; height: 640px; background: #ffffff; border: 1px solid rgba(15, 23, 42, 0.1); border-radius: 8px; overflow: hidden;">
                        <iframe id="hblPreviewFrame"
                                src="{{ route('ocean-export.hbl-print', ['id' => $latestShipmentId, 'embed' => 1]) }}"
                                @load="syncPreview()"
                                style="width: 100%; height: 100%; border: none; display: block;"></iframe>
                    </div>
                @else
                    <div style="padding: 48px 24px; text-align: center; color: #64748b; font-size: 13px;">
                        Create an Ocean Export shipment to preview live HBL stationery alignment here.
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Centered Alignment Settings Modal --}}
    <div x-show="showModal" x-cloak
         style="position: fixed; inset: 0; z-index: 3000; background: rgba(15, 23, 42, 0.48); overflow-y: auto;">
        <div style="min-height: 100%; display: flex; align-items: center; justify-content: center; padding: 24px;">
            <div @click.away="closeModal()"
                 style="background: #ffffff; width: 100%; max-width: 520px; border: 1px solid rgba(15, 23, 42, 0.1); border-radius: 12px; box-shadow: 0 16px 40px rgba(15, 23, 42, 0.2); overflow: hidden;">
                <div style="padding: 16px 20px; border-bottom: 1px solid rgba(15, 23, 42, 0.08); display: flex; align-items: center; justify-content: space-between;">
                    <h2 style="margin: 0; font-size: 15px; font-weight: 600; color: #0f172a;" x-text="form.id ? 'Edit alignment settings' : 'New alignment settings'"></h2>
                    <button type="button" @click="closeModal()" style="background: none; border: none; color: #64748b; font-size: 18px; line-height: 1; cursor: pointer;">&times;</button>
                </div>

                <form @submit.prevent="savePreset" style="padding: 20px;">
                    <div style="margin-bottom: 16px;">
                        <label style="display: block; font-size: 12px; font-weight: 500; color: #334155; margin-bottom: 4px;">Preset name</label>
                        <input type="text" x-model="form.preset_name" required placeholder="Main laser desk"
                               style="width: 100%; height: 36px; padding: 0 12px; font-size: 13px; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 8px; outline: none;">
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px;">
                        <div>
                            <label style="display: block; font-size: 12px; font-weight: 500; color: #334155; margin-bottom: 4px;">Template</label>
                            <select x-model="form.template_key" @change="syncPreview()"
                                    style="width: 100%; height: 36px; padding: 0 10px; font-size: 13px; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 8px; background: #ffffff;">
                                @foreach($templates as $tpl)
                                    <option value="{{ $tpl['key'] }}">{{ $tpl['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label style="display: block; font-size: 12px; font-weight: 500; color: #334155; margin-bottom: 4px;">Company scope</label>
                            <select x-model="form.company_id"
                                    style="width: 100%; height: 36px; padding: 0 10px; font-size: 13px; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 8px; background: #ffffff;">
                                <option value="">Global (all companies)</option>
                                @foreach($companies as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Page-Level Calibration --}}
                    <div style="padding: 12px; background: #f8fafc; border: 1px solid rgba(15, 23, 42, 0.08); border-radius: 8px; margin-bottom: 16px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                            <span style="font-size: 12px; font-weight: 500; color: #0f172a;">Page calibration</span>
                            <button type="button" @click="resetPageCalibration()"
                                    style="background: none; border: none; font-size: 11px; color: #405189; cursor: pointer; padding: 0;">
                                Reset page
                            </button>
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px;">
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 500; color: #475569; margin-bottom: 4px;">Page X (mm)</label>
                                <input type="number" step="0.5" min="-50" max="50" x-model.number="form.offset_x_mm" @input="syncPreview()" required
                                       style="width: 100%; height: 34px; padding: 0 10px; font-size: 13px; font-variant-numeric: tabular-nums; color: #0f172a; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 500; color: #475569; margin-bottom: 4px;">Page Y (mm)</label>
                                <input type="number" step="0.5" min="-50" max="50" x-model.number="form.offset_y_mm" @input="syncPreview()" required
                                       style="width: 100%; height: 34px; padding: 0 10px; font-size: 13px; font-variant-numeric: tabular-nums; color: #0f172a; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 500; color: #475569; margin-bottom: 4px;">Scale (%)</label>
                                <input type="number" step="0.5" min="70" max="130" x-model.number="form.scale_pct" @input="syncPreview()" required
                                       style="width: 100%; height: 34px; padding: 0 10px; font-size: 13px; font-variant-numeric: tabular-nums; color: #0f172a; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px;">
                            </div>
                        </div>
                    </div>

                    {{-- Per-Field Fine Calibration --}}
                    <div style="padding: 12px; background: #f8fafc; border: 1px solid rgba(15, 23, 42, 0.08); border-radius: 8px; margin-bottom: 16px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                            <span style="font-size: 12px; font-weight: 500; color: #0f172a;">Field fine-tuning</span>
                            <button type="button" x-show="selectedFieldId" @click="clearSelectedFieldOffset()"
                                    style="background: none; border: none; font-size: 11px; color: #405189; cursor: pointer; padding: 0;">
                                Reset field
                            </button>
                        </div>
                        <div style="margin-bottom: 10px;">
                            <label style="display: block; font-size: 11px; font-weight: 500; color: #475569; margin-bottom: 4px;">Select HBL field</label>
                            <select x-model="selectedFieldId" @change="loadFieldInputs()"
                                    style="width: 100%; height: 34px; padding: 0 10px; font-size: 12px; color: #0f172a; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px;">
                                <option value="">Choose a field from template...</option>
                                <template x-for="f in templateFields" :key="f.id">
                                    <option :value="f.id" x-text="f.label + (form.field_offsets[f.id] ? ' (adjusted)' : '')"></option>
                                </template>
                            </select>
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px;">
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 500; color: #475569; margin-bottom: 4px;">Field dX (px)</label>
                                <input type="number" step="1" x-model.number="fieldDx" :disabled="!selectedFieldId" @input="updateFieldOffset()"
                                       style="width: 100%; height: 34px; padding: 0 10px; font-size: 13px; font-variant-numeric: tabular-nums; color: #0f172a; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 500; color: #475569; margin-bottom: 4px;">Field dY (px)</label>
                                <input type="number" step="1" x-model.number="fieldDy" :disabled="!selectedFieldId" @input="updateFieldOffset()"
                                       style="width: 100%; height: 34px; padding: 0 10px; font-size: 13px; font-variant-numeric: tabular-nums; color: #0f172a; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px;">
                            </div>
                            <div>
                                <label style="display: block; font-size: 11px; font-weight: 500; color: #475569; margin-bottom: 4px;">Font size (px)</label>
                                <input type="number" step="0.5" min="6" max="24" placeholder="auto" x-model="fieldFont" :disabled="!selectedFieldId" @input="updateFieldOffset()"
                                       style="width: 100%; height: 34px; padding: 0 10px; font-size: 13px; font-variant-numeric: tabular-nums; color: #0f172a; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px;">
                            </div>
                        </div>
                    </div>

                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; color: #334155; cursor: pointer; margin-bottom: 20px;">
                        <input type="checkbox" x-model="form.is_default" style="width: 16px; height: 16px; accent-color: #405189;">
                        <span>Set as default preset for this template</span>
                    </label>

                    <div style="display: flex; justify-content: flex-end; gap: 8px; border-top: 1px solid rgba(15, 23, 42, 0.08); padding-top: 16px;">
                        <button type="button" @click="closeModal()"
                                style="height: 36px; padding: 0 16px; font-size: 13px; font-weight: 500; background: #ffffff; color: #475569; border: 1px solid #cbd5e1; border-radius: 8px; cursor: pointer;">
                            Cancel
                        </button>
                        <button type="submit" :disabled="saving"
                                style="height: 36px; padding: 0 16px; font-size: 13px; font-weight: 500; background: #405189; color: #ffffff; border: 1px solid #364574; border-radius: 8px; cursor: pointer;">
                            <span x-text="saving ? 'Saving...' : 'Save preset'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function hblAlignmentManager() {
    const initialPresets = @json($presets);
    const first = initialPresets[0] || null;
    return {
        presets: initialPresets,
        companies: @json($companies),
        templates: @json($templates),
        templateFields: [],
        selectedId: first ? first.id : null,
        selectedFieldId: '',
        fieldDx: 0,
        fieldDy: 0,
        fieldFont: '',
        showModal: false,
        saving: false,
        form: {
            id: null,
            preset_name: '',
            template_key: 'silk_container',
            company_id: '',
            offset_x_mm: 0,
            offset_y_mm: 0,
            scale_pct: 100,
            field_offsets: {},
            is_default: false,
        },
        init() {
            window.addEventListener('message', (event) => {
                if (event.origin !== window.location.origin || !event.data) return;
                if (event.data.type === 'hbl-align-fields') {
                    this.templateFields = event.data.fields || [];
                    if (this.selectedFieldId && !this.templateFields.some(f => f.id === this.selectedFieldId)) {
                        this.selectedFieldId = '';
                    }
                } else if (event.data.type === 'hbl-align-field-selected' && event.data.fieldId) {
                    this.selectedFieldId = event.data.fieldId;
                    this.loadFieldInputs();
                }
            });
        },
        get activeTemplate() {
            if (this.showModal) return this.form.template_key;
            const sel = this.presets.find(p => p.id === this.selectedId);
            return sel ? sel.template_key : 'silk_container';
        },
        get liveOffsetX() {
            if (this.showModal) return Number(this.form.offset_x_mm || 0);
            const sel = this.presets.find(p => p.id === this.selectedId);
            return sel ? Number(sel.offset_x_mm || 0) : 0;
        },
        get liveOffsetY() {
            if (this.showModal) return Number(this.form.offset_y_mm || 0);
            const sel = this.presets.find(p => p.id === this.selectedId);
            return sel ? Number(sel.offset_y_mm || 0) : 0;
        },
        get liveScale() {
            if (this.showModal) return Number(this.form.scale_pct || 100);
            const sel = this.presets.find(p => p.id === this.selectedId);
            return sel ? Number(sel.scale_pct || 100) : 100;
        },
        get liveFieldOffsets() {
            if (this.showModal) return this.form.field_offsets || {};
            const sel = this.presets.find(p => p.id === this.selectedId);
            return (sel && sel.field_offsets) ? sel.field_offsets : {};
        },
        activePreviewTitle() {
            if (this.showModal) return this.form.preset_name || 'Unsaved preset preview';
            const sel = this.presets.find(p => p.id === this.selectedId);
            return sel ? sel.preset_name : 'Default HBL document preview';
        },
        fieldOverrideCount(preset) {
            return preset && preset.field_offsets ? Object.keys(preset.field_offsets).length : 0;
        },
        templateLabel(key) {
            const t = this.templates.find(x => x.key === key);
            return t ? t.name : key;
        },
        companyName(id) {
            if (!id) return 'Global';
            const c = this.companies.find(x => String(x.id) === String(id));
            return c ? c.name : ('Company #' + id);
        },
        formatMm(val) {
            const n = Number(val || 0);
            return (n > 0 ? '+' : '') + n.toFixed(1) + ' mm';
        },
        selectPreset(preset) {
            this.selectedId = preset.id;
            this.syncPreview();
        },
        syncPreview() {
            const frame = document.getElementById('hblPreviewFrame');
            if (!frame || !frame.contentWindow) return;
            const payload = {
                type: 'hbl-align-preview',
                templateKey: this.activeTemplate,
                offsetX: this.liveOffsetX,
                offsetY: this.liveOffsetY,
                scalePct: this.liveScale,
                fieldOffsets: this.liveFieldOffsets,
            };
            if (typeof frame.contentWindow.applyAlignPreview === 'function') {
                frame.contentWindow.applyAlignPreview(payload);
            } else {
                frame.contentWindow.postMessage(payload, window.location.origin);
            }
        },
        loadFieldInputs() {
            const fo = (this.form.field_offsets || {})[this.selectedFieldId] || {};
            this.fieldDx = Number(fo.dx || 0);
            this.fieldDy = Number(fo.dy || 0);
            this.fieldFont = fo.fontSize || '';
        },
        updateFieldOffset() {
            if (!this.selectedFieldId) return;
            const dx = Number(this.fieldDx || 0);
            const dy = Number(this.fieldDy || 0);
            const fs = this.fieldFont !== '' && this.fieldFont !== null ? Number(this.fieldFont) : null;
            if (!this.form.field_offsets) this.form.field_offsets = {};
            if (dx === 0 && dy === 0 && !fs) {
                delete this.form.field_offsets[this.selectedFieldId];
            } else {
                this.form.field_offsets[this.selectedFieldId] = { dx, dy, fontSize: fs };
            }
            this.syncPreview();
        },
        clearSelectedFieldOffset() {
            if (!this.selectedFieldId) return;
            if (this.form.field_offsets) delete this.form.field_offsets[this.selectedFieldId];
            this.fieldDx = 0;
            this.fieldDy = 0;
            this.fieldFont = '';
            this.syncPreview();
        },
        resetPageCalibration() {
            this.form.offset_x_mm = 0;
            this.form.offset_y_mm = 0;
            this.form.scale_pct = 100;
            this.syncPreview();
        },
        openNew() {
            this.form = {
                id: null,
                preset_name: '',
                template_key: this.activeTemplate || 'silk_container',
                company_id: '',
                offset_x_mm: 0,
                offset_y_mm: 0,
                scale_pct: 100,
                field_offsets: {},
                is_default: false,
            };
            this.selectedFieldId = '';
            this.fieldDx = 0;
            this.fieldDy = 0;
            this.fieldFont = '';
            this.showModal = true;
            this.$nextTick(() => this.syncPreview());
        },
        openEdit(preset) {
            this.selectedId = preset.id;
            this.form = {
                id: preset.id,
                preset_name: preset.preset_name,
                template_key: preset.template_key,
                company_id: preset.company_id || '',
                offset_x_mm: Number(preset.offset_x_mm),
                offset_y_mm: Number(preset.offset_y_mm),
                scale_pct: Number(preset.scale_pct),
                field_offsets: JSON.parse(JSON.stringify(preset.field_offsets || {})),
                is_default: !!preset.is_default,
            };
            this.selectedFieldId = '';
            this.fieldDx = 0;
            this.fieldDy = 0;
            this.fieldFont = '';
            this.showModal = true;
            this.$nextTick(() => this.syncPreview());
        },
        closeModal() {
            this.showModal = false;
            this.$nextTick(() => this.syncPreview());
        },
        async savePreset() {
            this.saving = true;
            try {
                const payload = {
                    ...this.form,
                    company_id: this.form.company_id ? Number(this.form.company_id) : null,
                };
                const res = await fetch('/super-admin/hbl-alignment', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify(payload),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    showToast('error', data.message || 'Failed to save alignment preset');
                    return;
                }
                const saved = data.preset;
                if (saved.is_default) {
                    this.presets.forEach(p => {
                        if (p.template_key === saved.template_key && String(p.company_id || '') === String(saved.company_id || '')) {
                            p.is_default = false;
                        }
                    });
                }
                const idx = this.presets.findIndex(p => p.id === saved.id);
                if (idx >= 0) this.presets.splice(idx, 1, saved);
                else this.presets.push(saved);

                this.selectedId = saved.id;
                this.showModal = false;
                this.$nextTick(() => this.syncPreview());
                showToast('success', 'Alignment preset saved');
            } catch (e) {
                showToast('error', 'Failed to save alignment preset');
            } finally {
                this.saving = false;
            }
        },
        async deletePreset(preset) {
            if (!confirm('Delete alignment preset "' + preset.preset_name + '"?')) return;
            try {
                const res = await fetch('/super-admin/hbl-alignment/' + preset.id, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    this.presets = this.presets.filter(p => p.id !== preset.id);
                    if (this.selectedId === preset.id) {
                        this.selectedId = this.presets[0] ? this.presets[0].id : null;
                    }
                    this.$nextTick(() => this.syncPreview());
                    showToast('success', 'Alignment preset deleted');
                } else {
                    showToast('error', data.message || 'Failed to delete preset');
                }
            } catch (e) {
                showToast('error', 'Failed to delete preset');
            }
        }
    };
}
</script>
@endpush
