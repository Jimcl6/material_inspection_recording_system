<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { route } from 'ziggy-js';
import TabletFormStepper from '@/Components/Tablet/TabletFormStepper.vue';
import NumericKeypadDialog from '@/Components/NumericKeypadDialog.vue';
import NumericKeypadField from '@/Components/NumericKeypadField.vue';
import TabletTextKeyboardDialog from '@/Components/TabletTextKeyboardDialog.vue';
import TabletTextKeyboardField from '@/Components/TabletTextKeyboardField.vue';
import { useTabletMode } from '@/Composables/useTabletMode';

interface User {
    id: number;
    name: string;
}

interface TemplateField {
    key: string;
    label: string;
}

interface CheckItem {
    key: string;
    label: string;
    requirement_text?: string;
    requirement?: string;
}

interface ItemConfig {
    id: number;
    checksheet_type_id: number;
    item_code: string;
    item_name: string | null;
    validation_rules?: Record<string, any>;
}

interface ChecksheetType {
    id: number;
    key: string;
    name: string;
    material_fields: TemplateField[];
    check_items: CheckItem[];
    item_configs: ItemConfig[];
}

interface ChecksheetSample {
    check_item_key: string;
    check_item_label: string;
    requirement_text?: string | null;
    sample_values: string[];
    sort_order: number;
}

interface Checksheet {
    id?: number;
    checksheet_type_id: number;
    item_config_id?: number | null;
    item_code?: string | null;
    item_name?: string | null;
    month_year?: string | null;
    production_date?: string | null;
    machine_no?: string | null;
    letter_code?: string | null;
    prod_qty?: number | null;
    job_number?: string | null;
    quantity?: number | null;
    temperature?: number | null;
    material_fields?: Record<string, string>;
    operator_id?: number | null;
    technician_id?: number | null;
    checked_by_id?: number | null;
    operator_name_raw?: string | null;
    technician_name_raw?: string | null;
    checked_by_name_raw?: string | null;
    remarks?: string | null;
    samples?: ChecksheetSample[];
}

interface ActiveSampleKeypad {
    rowIndex: number;
    sampleIndex: number;
    sessionKey: string;
}

const NUMERIC_SAMPLE_KEYS = new Set([
    'collapse_depth',
    'collapse_time',
    'strength',
    'measurement_1',
    'measurement_2',
    'measurement_3',
    'measurement_4',
    'measurement_5',
]);

const diaphragmDataRecordingRules = (strengthMin = 0.30): Record<string, any> => ({
    strength_min: strengthMin,
    measurement_1_type: 'data_recording',
    measurement_1_min: null,
    measurement_1_max: null,
    circumference_diff_type: 'data_recording',
    circumference_diff_max: null,
});

const diaphragmFormulaRules = (
    strengthMin: number,
    measurementOneMin: number,
    measurementOneMax: number,
): Record<string, any> => ({
    strength_min: strengthMin,
    measurement_1_type: 'range',
    measurement_1_min: measurementOneMin,
    measurement_1_max: measurementOneMax,
    circumference_diff_type: 'max_limit',
    circumference_diff_max: 0.30,
});

const LEGACY_DIAPHRAGM_RULES: Record<string, Record<string, any>> = {
    DFB8402000: diaphragmDataRecordingRules(0.40),
    DFB8402001: diaphragmDataRecordingRules(0.40),
    DFB660220P: diaphragmDataRecordingRules(),
    DFB660023P: {
        ...diaphragmFormulaRules(0.30, 7.890, 7.950),
    },
    DFB660024P: {
        ...diaphragmFormulaRules(0.30, 7.890, 7.950),
    },
    DFB660050P: {
        ...diaphragmFormulaRules(0.30, 8.250, 8.390),
    },
    DFB6602000: diaphragmDataRecordingRules(),
    DFB6602001: diaphragmDataRecordingRules(),
    DFB5902000: diaphragmDataRecordingRules(),
    DFB5902001: diaphragmDataRecordingRules(),
    DFB4805004: diaphragmDataRecordingRules(),
    DFB6602201: diaphragmDataRecordingRules(),
    DFB660240P: {
        ...diaphragmFormulaRules(0.30, 7.890, 7.950),
    },
    DFB660221P: diaphragmDataRecordingRules(),
    DFB480300P: {
        ...diaphragmFormulaRules(0.15, 7.280, 7.590),
    },
    DFB660024V: {
        ...diaphragmFormulaRules(0.30, 7.890, 7.950),
    },
    DFB4803000: {
        strength_min: 0.15,
        measurement_1_type: 'not_recorded',
        measurement_1_min: null,
        measurement_1_max: null,
        circumference_diff_type: 'data_recording',
        circumference_diff_max: null,
    },
};

const props = defineProps<{
    users: User[];
    types: ChecksheetType[];
    checksheet?: Checksheet;
    formMode?: 'create' | 'edit' | 'duplicate';
    sourceChecksheetId?: number | null;
    duplicateSequenceMode?: 'next_letter' | 'same_letter_new_run';
    sourceJobNumber?: string | null;
    sourceProdQty?: number | null;
    sourceLetterCode?: string | null;
}>();

const mode = computed(() => props.formMode || (props.checksheet?.id ? 'edit' : 'create'));
const isEdit = computed(() => mode.value === 'edit');
const isDuplicate = computed(() => mode.value === 'duplicate');
const duplicateSequenceMode = computed(() => props.duplicateSequenceMode || 'next_letter');
const isSameLetterNewRun = computed(() => isDuplicate.value && duplicateSequenceMode.value === 'same_letter_new_run');
const isNextLetterDuplicate = computed(() => isDuplicate.value && duplicateSequenceMode.value === 'next_letter');
const canAutoManageLetterCode = computed(() => !isEdit.value);
const canRefreshLetterCode = computed(() => canAutoManageLetterCode.value && !isSameLetterNewRun.value);
const hasTypes = computed(() => props.types.length > 0);
const firstType = props.types[0] || null;
const { isTabletMode } = useTabletMode();
const currentStep = ref(isNextLetterDuplicate.value ? 1 : 0);
const tabletSteps = ['Template', 'Production and material', 'Samples', 'Personnel and save'];
const sourceMaterialFields = { ...(props.checksheet?.material_fields || {}) };
const sourceLotQuantity = props.checksheet?.quantity ?? null;
const activeSampleKeypad = ref<ActiveSampleKeypad | null>(null);
const activeSampleTextKeyboard = ref<ActiveSampleKeypad | null>(null);
const lastSampleTriggerId = ref('');
let letterCodeRequestId = 0;

const dateInputValue = (value: string | null | undefined): string => {
    if (!value) {
        return new Date().toISOString().split('T')[0];
    }

    return String(value).split('T')[0];
};

const form = useForm({
    checksheet_type_id: props.checksheet?.checksheet_type_id || firstType?.id || null,
    item_config_id: props.checksheet?.item_config_id || null,
    item_code: props.checksheet?.item_code || '',
    item_name: props.checksheet?.item_name || '',
    month_year: props.checksheet?.month_year || '',
    production_date: dateInputValue(props.checksheet?.production_date),
    machine_no: props.checksheet?.machine_no || '',
    letter_code: props.checksheet?.letter_code || (canAutoManageLetterCode.value ? 'A' : ''),
    prod_qty: props.checksheet?.prod_qty ?? null,
    job_number: props.checksheet?.job_number || '',
    quantity: props.checksheet?.quantity ?? null,
    temperature: props.checksheet?.temperature ?? null,
    duplicate_sequence_mode: props.formMode === 'duplicate' ? duplicateSequenceMode.value : null,
    source_checksheet_id: props.sourceChecksheetId || null,
    material_fields: props.checksheet?.material_fields || {},
    operator_id: props.checksheet?.operator_id || null,
    technician_id: props.checksheet?.technician_id || null,
    checked_by_id: props.checksheet?.checked_by_id || null,
    operator_name_raw: props.checksheet?.operator_name_raw || '',
    technician_name_raw: props.checksheet?.technician_name_raw || '',
    checked_by_name_raw: props.checksheet?.checked_by_name_raw || '',
    remarks: props.checksheet?.remarks || '',
    samples: props.checksheet?.samples?.length ? props.checksheet.samples : [],
});

const selectedType = computed(() => props.types.find(type => type.id === Number(form.checksheet_type_id)) || firstType);

const normalizedLotFieldValue = (value: string | null | undefined): string => String(value ?? '').trim();
const normalizedLotQuantity = (value: number | string | null | undefined): number | null => {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const numericValue = Number(value);
    return Number.isFinite(numericValue) ? numericValue : null;
};
const sourceLotFields = props.types.find(type => type.id === props.checksheet?.checksheet_type_id)?.material_fields ?? [];
const hasConfiguredLotFields = sourceLotFields.length > 0;
const hasChangedLotField = computed(() => sourceLotFields.some(field => {
    const lotNumber = normalizedLotFieldValue(form.material_fields?.[field.key]);
    return lotNumber !== '' && lotNumber !== normalizedLotFieldValue(sourceMaterialFields[field.key]);
}));
const hasChangedLotQuantity = computed(() => (
    normalizedLotQuantity(form.quantity) !== normalizedLotQuantity(sourceLotQuantity)
));
const hasJobNumber = computed(() => form.job_number.trim() !== '');
const jobNumberRequiredMessage = 'Enter the Job Number for this run.';
const hasRequiredLotChange = computed(() => hasConfiguredLotFields
    ? hasChangedLotField.value
    : hasChangedLotQuantity.value);
const nextLetterLotChangeMessage = hasConfiguredLotFields
    ? 'Enter at least one new Material Lot Number before continuing.'
    : 'Change the Lot Quantity before continuing.';
const nextStepDisabled = computed(() => (
    currentStep.value === 1
    && isNextLetterDuplicate.value
    && (!hasJobNumber.value || !hasRequiredLotChange.value)
));
const nextStepDisabledMessage = computed(() => {
    if (!nextStepDisabled.value) {
        return '';
    }

    return hasJobNumber.value ? nextLetterLotChangeMessage : jobNumberRequiredMessage;
});

const itemConfigs = computed(() => selectedType.value?.item_configs || []);

const selectedItemConfig = computed(() => itemConfigs.value.find(config => config.id === Number(form.item_config_id)) || null);

const normalizeItemCode = (value: string | null | undefined): string => String(value || '').trim().toUpperCase();

const extractEmployeeBadgeName = (value: string | null | undefined): string | null => {
    const rawValue = String(value ?? '').trim();
    const commaParts = rawValue.split(',').map(part => part.trim());

    if (commaParts.length === 3 && commaParts.every(part => part !== '')) {
        return commaParts[1];
    }

    const badgeMatch = rawValue.match(/^(?=\S*\d)[A-Z0-9-]+\s+(.+)\s+(regular|contractual|probationary)$/i);

    return badgeMatch?.[1]?.trim() || null;
};

const normalizeOperatorNameRaw = (): void => {
    const badgeName = extractEmployeeBadgeName(form.operator_name_raw);

    if (badgeName) {
        form.operator_name_raw = badgeName;
    }
};

const normalizeTechnicianNameRaw = (): void => {
    const badgeName = extractEmployeeBadgeName(form.technician_name_raw);

    if (badgeName) {
        form.technician_name_raw = badgeName;
    }
};

const typedItemConfig = computed(() => {
    const itemCode = normalizeItemCode(form.item_code);
    if (!itemCode) {
        return null;
    }

    return itemConfigs.value.find(config => normalizeItemCode(config.item_code) === itemCode) || null;
});

const activeValidationRules = computed<Record<string, any>>(() => {
    const itemCode = String(form.item_code || selectedItemConfig.value?.item_code || '').trim().toUpperCase();

    return selectedItemConfig.value?.validation_rules
        || typedItemConfig.value?.validation_rules
        || LEGACY_DIAPHRAGM_RULES[itemCode]
        || {};
});

const hasActiveValidationRules = computed(() => Object.keys(activeValidationRules.value).length > 0);

const needsItemCodeValidation = computed(() => selectedType.value?.key === 'diaphragm' && !hasActiveValidationRules.value);

const normalizedRequirement = (item: CheckItem): string => item.requirement_text || item.requirement || '';

const makeSamples = (type: ChecksheetType | null): ChecksheetSample[] => {
    return (type?.check_items || []).map((item, index) => ({
        check_item_key: item.key,
        check_item_label: item.label,
        requirement_text: normalizedRequirement(item),
        sample_values: ['', '', '', '', ''],
        sort_order: index,
    }));
};

const syncTemplateFields = (resetSamples = false) => {
    const type = selectedType.value;
    if (!type) {
        return;
    }

    const nextFields: Record<string, string> = {};
    type.material_fields.forEach(field => {
        nextFields[field.key] = form.material_fields?.[field.key] || '';
    });
    form.material_fields = nextFields;

    if (resetSamples || !form.samples.length) {
        form.samples = makeSamples(type);
        return;
    }

    const existing = new Map<string, ChecksheetSample>(
        form.samples.map((sample: ChecksheetSample) => [sample.check_item_key, sample])
    );
    form.samples = type.check_items.map((item, index) => {
        const sample = existing.get(item.key);
        return {
            check_item_key: item.key,
            check_item_label: item.label,
            requirement_text: normalizedRequirement(item),
            sample_values: sample?.sample_values?.length === 5 ? sample.sample_values : ['', '', '', '', ''],
            sort_order: index,
        };
    });
};

const clearMaterialFields = (): void => {
    const type = selectedType.value;
    if (!type) {
        return;
    }

    const nextFields: Record<string, string> = {};
    type.material_fields.forEach(field => {
        nextFields[field.key] = '';
    });
    form.material_fields = nextFields;
};

const refreshLetterCode = async (): Promise<void> => {
    const requestId = ++letterCodeRequestId;
    if (!canRefreshLetterCode.value || !form.checksheet_type_id || !form.production_date) {
        return;
    }

    if (isNextLetterDuplicate.value && requestId > 1) {
        form.letter_code = '';
    }
    const url = new URL(route('welding-checksheets.next-letter-code'), window.location.origin);
    url.searchParams.set('checksheet_type_id', String(form.checksheet_type_id));
    url.searchParams.set('production_date', String(form.production_date));

    const optionalParams: Record<string, string | number | null> = {
        item_code: form.item_code || null,
        machine_no: form.machine_no || null,
        job_number: form.job_number.trim() || null,
        source_checksheet_id: isNextLetterDuplicate.value ? form.source_checksheet_id : null,
    };

    Object.entries(optionalParams).forEach(([key, value]) => {
        if (value !== null && value !== '') {
            url.searchParams.set(key, String(value));
        }
    });

    try {
        const response = await fetch(url.toString(), {
            headers: { Accept: 'application/json' },
        });
        if (!response.ok || requestId !== letterCodeRequestId) {
            return;
        }

        const payload = await response.json();
        if (requestId === letterCodeRequestId && payload?.letter_code) {
            form.letter_code = payload.letter_code;
        }
    } catch {
        // The server assigns the letter if the preview is unavailable.
    }
};

watch(() => form.checksheet_type_id, () => {
    form.item_config_id = null;
    form.item_code = '';
    form.item_name = '';
    syncTemplateFields(true);
});

watch(() => form.item_config_id, () => {
    if (selectedItemConfig.value) {
        form.item_code = selectedItemConfig.value.item_code;
        form.item_name = selectedItemConfig.value.item_name || '';
    }
});

watch(() => form.item_code, newCode => {
    const itemCode = normalizeItemCode(newCode);
    if (!itemCode) {
        form.item_config_id = null;
        return;
    }

    if (selectedItemConfig.value && normalizeItemCode(selectedItemConfig.value.item_code) !== itemCode) {
        form.item_config_id = null;
        return;
    }

    if (!selectedItemConfig.value && typedItemConfig.value) {
        form.item_config_id = typedItemConfig.value.id;
    }
});

watch(activeValidationRules, rules => {
    if (rules.measurement_1_type !== 'not_recorded') {
        return;
    }

    const measurementOne = sampleByKey('measurement_1');
    if (measurementOne) {
        measurementOne.sample_values = ['', '', '', '', ''];
    }
});

watch(
    () => [form.checksheet_type_id, form.item_code, form.production_date, form.machine_no, form.job_number],
    () => {
        void refreshLetterCode();
    },
    { immediate: true }
);

watch(hasJobNumber, hasNumber => {
    if (isNextLetterDuplicate.value && hasNumber) {
        form.clearErrors('job_number');
    }
});

if (!form.samples.length && firstType) {
    syncTemplateFields(true);
} else {
    syncTemplateFields(false);
}

const focusJobNumber = () => {
    void nextTick(() => {
        document.getElementById('welding-job-number')?.focus();
    });
};

onMounted(() => {
    if (!isSameLetterNewRun.value && (!isNextLetterDuplicate.value || isTabletMode.value)) {
        return;
    }

    focusJobNumber();
});

const submit = () => {
    if (!hasTypes.value) {
        form.setError('checksheet_type_id', 'No active welding checksheet types are available.');
        return;
    }

    if (isNextLetterDuplicate.value && !hasJobNumber.value) {
        form.setError('job_number', jobNumberRequiredMessage);
        currentStep.value = 1;
        focusJobNumber();
        return;
    }

    form.item_code = String(form.item_code || '').trim();
    form.item_name = String(form.item_name || '').trim();
    normalizeOperatorNameRaw();
    normalizeTechnicianNameRaw();

    if (isEdit.value && props.checksheet) {
        form.put(route('welding-checksheets.update', props.checksheet.id));
        return;
    }

    form.post(route('welding-checksheets.store'), {
        onError: errors => {
            if (isNextLetterDuplicate.value && (errors.job_number || errors.material_fields || errors.quantity || errors.letter_code)) {
                currentStep.value = 1;
                if (errors.job_number) {
                    focusJobNumber();
                }
            }
        },
    });
};

const submitLabel = computed(() => {
    if (form.processing) {
        return 'Saving...';
    }

    if (isEdit.value) {
        return 'Update Checksheet';
    }

    return isDuplicate.value ? 'Submit' : 'Create Checksheet';
});

const validationSummary = computed(() => {
    const rules = activeValidationRules.value;
    const entries: string[] = [];

    if (selectedType.value?.check_items?.some(item => item.key === 'appearance')) {
        entries.push('Appearance P or /');
    }
    if (rules.strength_min) {
        entries.push(`Strength >= ${rules.strength_min}`);
    }
    if (rules.measurement_1_type === 'range') {
        entries.push(`Measurement 1 ${rules.measurement_1_min} to ${rules.measurement_1_max}`);
    }
    if (rules.measurement_1_type === 'data_recording') {
        entries.push('Measurement 1 data recording only');
    }
    if (rules.measurement_1_type === 'not_recorded') {
        entries.push('Measurement 1 not recorded');
    }
    if (rules.circumference_diff_type === 'max_limit') {
        entries.push(`Circumference diff <= ${rules.circumference_diff_max}`);
    }
    if (rules.circumference_diff_type === 'data_recording') {
        entries.push('Circumference diff data recording only');
    }
    if (rules.collapse_depth_min) {
        entries.push(`Collapse depth >= ${rules.collapse_depth_min}`);
    }
    if (rules.collapse_time_min && rules.collapse_time_max) {
        entries.push(`Collapse time ${rules.collapse_time_min} to ${rules.collapse_time_max}`);
    }

    return entries;
});

const numericSampleValue = (value: string | null | undefined): number | null => {
    const trimmed = String(value ?? '').trim();
    if (!trimmed || trimmed === '/') {
        return null;
    }

    const numericValue = Number(trimmed);
    return Number.isFinite(numericValue) ? numericValue : null;
};

const sampleByKey = (key: string): ChecksheetSample | undefined => {
    return form.samples.find(sample => sample.check_item_key === key);
};

const circumferenceDiffLimit = computed<number | null>(() => {
    const rules = activeValidationRules.value;
    if (rules.circumference_diff_type !== 'max_limit') {
        return null;
    }

    const limit = Number(rules.circumference_diff_max);
    return Number.isFinite(limit) ? limit : null;
});

const measurementOneRange = computed<{ min: number; max: number } | null>(() => {
    const rules = activeValidationRules.value;
    if (rules.measurement_1_type !== 'range') {
        return null;
    }

    const min = Number(rules.measurement_1_min);
    const max = Number(rules.measurement_1_max);
    return Number.isFinite(min) && Number.isFinite(max) ? { min, max } : null;
});

const strengthMinimum = computed<number | null>(() => {
    if (selectedType.value?.key !== 'diaphragm') {
        return null;
    }

    const min = Number(activeValidationRules.value.strength_min ?? 0.30);
    return Number.isFinite(min) ? min : null;
});

const circumferenceDiff = (sample: ChecksheetSample, index: number): number | null => {
    if (!['measurement_2', 'measurement_3', 'measurement_4', 'measurement_5'].includes(sample.check_item_key)) {
        return null;
    }

    const centerValue = numericSampleValue(sampleByKey('measurement_1')?.sample_values[index]);
    const measuredValue = numericSampleValue(sample.sample_values[index]);
    if (centerValue === null || measuredValue === null) {
        return null;
    }

    return Math.abs(measuredValue - centerValue) / 2;
};

const hasCircumferenceDiffError = (sample: ChecksheetSample, index: number): boolean => {
    const limit = circumferenceDiffLimit.value;
    const diff = circumferenceDiff(sample, index);

    return limit !== null && diff !== null && diff > limit;
};

const hasAppearanceError = (sample: ChecksheetSample, index: number): boolean => {
    if (sample.check_item_key !== 'appearance') {
        return false;
    }

    const value = String(sample.sample_values[index] ?? '').trim().toUpperCase();
    return value !== '' && value !== '/' && value !== 'P';
};

const hasStrengthError = (sample: ChecksheetSample, index: number): boolean => {
    const min = strengthMinimum.value;
    const value = numericSampleValue(sample.sample_values[index]);

    return sample.check_item_key === 'strength'
        && min !== null
        && value !== null
        && value < min;
};

const hasMeasurementOneError = (sample: ChecksheetSample, index: number): boolean => {
    const range = measurementOneRange.value;
    const value = numericSampleValue(sample.sample_values[index]);

    return sample.check_item_key === 'measurement_1'
        && range !== null
        && value !== null
        && (value < range.min || value > range.max);
};

const hasMeasurementOneNotRecordedError = (sample: ChecksheetSample, index: number): boolean => {
    const value = String(sample.sample_values[index] ?? '').trim();

    return sample.check_item_key === 'measurement_1'
        && activeValidationRules.value.measurement_1_type === 'not_recorded'
        && value !== ''
        && value !== '/';
};

const hasSampleInputError = (sample: ChecksheetSample, index: number): boolean => {
    return hasAppearanceError(sample, index)
        || hasStrengthError(sample, index)
        || hasMeasurementOneError(sample, index)
        || hasMeasurementOneNotRecordedError(sample, index)
        || hasCircumferenceDiffError(sample, index);
};

const sampleInputClass = (sample: ChecksheetSample, index: number): string[] => {
    if (isSampleInputDisabled(sample)) {
        return ['border-gray-200', 'bg-gray-100', 'text-gray-400', 'cursor-not-allowed'];
    }

    if (!hasSampleInputError(sample, index)) {
        return ['border-gray-300', 'focus:border-indigo-500', 'focus:ring-indigo-500'];
    }

    return ['sample-input-invalid'];
};

const isSampleInputDisabled = (sample: ChecksheetSample): boolean => {
    return sample.check_item_key === 'measurement_1'
        && activeValidationRules.value.measurement_1_type === 'not_recorded';
};

const isNumericSampleInput = (sample: ChecksheetSample): boolean => {
    return NUMERIC_SAMPLE_KEYS.has(sample.check_item_key) && !isSampleInputDisabled(sample);
};

const sampleCellId = (rowIndex: number, sampleIndex: number): string => {
    return `welding-sample-${rowIndex}-${sampleIndex}`;
};

const sampleTextCellId = (rowIndex: number, sampleIndex: number): string => {
    return `welding-sample-text-${rowIndex}-${sampleIndex}`;
};

const currentSampleCellId = (): string => {
    if (!activeSampleKeypad.value) {
        return '';
    }

    return sampleCellId(activeSampleKeypad.value.rowIndex, activeSampleKeypad.value.sampleIndex);
};

const currentSampleTextCellId = (): string => {
    if (!activeSampleTextKeyboard.value) {
        return '';
    }

    return sampleTextCellId(activeSampleTextKeyboard.value.rowIndex, activeSampleTextKeyboard.value.sampleIndex);
};

const sampleButtonClass = (sample: ChecksheetSample, index: number): string[] => {
    if (!hasSampleInputError(sample, index)) {
        return ['border-gray-300', 'bg-white', 'text-gray-900'];
    }

    return ['sample-input-invalid'];
};

const activeSample = computed<ChecksheetSample | null>(() => {
    if (!activeSampleKeypad.value) {
        return null;
    }

    return form.samples[activeSampleKeypad.value.rowIndex] || null;
});

const activeSampleText = computed<ChecksheetSample | null>(() => {
    if (!activeSampleTextKeyboard.value) {
        return null;
    }

    return form.samples[activeSampleTextKeyboard.value.rowIndex] || null;
});

const activeSampleValue = computed(() => {
    if (!activeSampleKeypad.value || !activeSample.value) {
        return '';
    }

    return activeSample.value.sample_values[activeSampleKeypad.value.sampleIndex] || '';
});

const activeSampleTextValue = computed(() => {
    if (!activeSampleTextKeyboard.value || !activeSampleText.value) {
        return '';
    }

    return activeSampleText.value.sample_values[activeSampleTextKeyboard.value.sampleIndex] || '';
});

const activeSampleUnit = computed(() => {
    const label = activeSample.value?.check_item_label || '';
    const unit = label.match(/\(([^)]+)\)/)?.[1];

    return unit || '';
});

const activeSampleTitle = computed(() => {
    if (!activeSampleKeypad.value || !activeSample.value) {
        return 'Welding Sample';
    }

    return `${activeSample.value.check_item_label} - Sample ${activeSampleKeypad.value.sampleIndex + 1}`;
});

const activeSampleTextTitle = computed(() => {
    if (!activeSampleTextKeyboard.value || !activeSampleText.value) {
        return 'Welding Sample';
    }

    return `${activeSampleText.value.check_item_label} - Sample ${activeSampleTextKeyboard.value.sampleIndex + 1}`;
});

const numericSampleCells = (): Array<{ rowIndex: number; sampleIndex: number }> => {
    const cells: Array<{ rowIndex: number; sampleIndex: number }> = [];

    form.samples.forEach((sample, rowIndex) => {
        if (!isNumericSampleInput(sample)) {
            return;
        }

        sample.sample_values.forEach((_, sampleIndex) => {
            cells.push({ rowIndex, sampleIndex });
        });
    });

    return cells;
};

const nextSampleCell = computed(() => {
    if (!activeSampleKeypad.value) {
        return null;
    }

    const cells = numericSampleCells();
    const activeIndex = cells.findIndex(cell => (
        cell.rowIndex === activeSampleKeypad.value?.rowIndex
        && cell.sampleIndex === activeSampleKeypad.value?.sampleIndex
    ));

    return activeIndex >= 0 ? cells[activeIndex + 1] || null : null;
});

const showSampleKeypad = computed(() => activeSampleKeypad.value !== null);
const showSampleTextKeyboard = computed(() => activeSampleTextKeyboard.value !== null);

const openSampleKeypad = (rowIndex: number, sampleIndex: number): void => {
    const sample = form.samples[rowIndex];
    if (!sample || !isNumericSampleInput(sample)) {
        return;
    }

    activeSampleKeypad.value = {
        rowIndex,
        sampleIndex,
        sessionKey: `${sample.check_item_key}-${sampleIndex}-${Date.now()}`,
    };
};

const closeSampleKeypad = (): void => {
    lastSampleTriggerId.value = currentSampleCellId();
    activeSampleKeypad.value = null;
};

const openSampleTextKeyboard = (rowIndex: number, sampleIndex: number): void => {
    const sample = form.samples[rowIndex];
    if (!sample || isNumericSampleInput(sample) || isSampleInputDisabled(sample)) {
        return;
    }

    activeSampleTextKeyboard.value = {
        rowIndex,
        sampleIndex,
        sessionKey: `${sample.check_item_key}-text-${sampleIndex}-${Date.now()}`,
    };
};

const closeSampleTextKeyboard = (): void => {
    lastSampleTriggerId.value = currentSampleTextCellId();
    activeSampleTextKeyboard.value = null;
};

const restoreSampleFocus = (): void => {
    const triggerId = lastSampleTriggerId.value;
    if (!triggerId) {
        return;
    }

    nextTick(() => {
        document.getElementById(triggerId)?.focus();
    });
};

const commitSampleValue = (value: string): void => {
    if (!activeSampleKeypad.value || !activeSample.value) {
        return;
    }

    activeSample.value.sample_values[activeSampleKeypad.value.sampleIndex] = value;
};

const confirmSampleValue = (value: string): void => {
    commitSampleValue(value);
    closeSampleKeypad();
};

const confirmSampleValueAndOpenNext = (value: string): void => {
    const nextCell = nextSampleCell.value;
    commitSampleValue(value);

    if (!nextCell) {
        closeSampleKeypad();
        return;
    }

    openSampleKeypad(nextCell.rowIndex, nextCell.sampleIndex);
};

const confirmSampleTextValue = (value: string): void => {
    if (!activeSampleTextKeyboard.value || !activeSampleText.value) {
        return;
    }

    activeSampleText.value.sample_values[activeSampleTextKeyboard.value.sampleIndex] = value;
    closeSampleTextKeyboard();
};

const sampleRequirementText = (sample: ChecksheetSample): string => {
    const rules = activeValidationRules.value;

    if (sample.check_item_key === 'measurement_1') {
        if (rules.measurement_1_type === 'range') {
            return `${rules.measurement_1_min} to ${rules.measurement_1_max}`;
        }
        if (rules.measurement_1_type === 'not_recorded') {
            return 'Not recorded';
        }
        if (rules.measurement_1_type === 'data_recording') {
            return 'Data recording';
        }
    }

    if (['measurement_2', 'measurement_3', 'measurement_4', 'measurement_5'].includes(sample.check_item_key)) {
        if (rules.circumference_diff_type === 'max_limit') {
            return `Difference <= ${rules.circumference_diff_max}`;
        }
        if (rules.circumference_diff_type === 'data_recording') {
            return 'Data recording';
        }
    }

    return sample.requirement_text || '-';
};

const sampleInputTitle = (sample: ChecksheetSample, index: number): string | undefined => {
    if (hasAppearanceError(sample, index)) {
        return 'Appearance must be P or /.';
    }

    const min = strengthMinimum.value;
    const strengthValue = numericSampleValue(sample.sample_values[index]);
    if (sample.check_item_key === 'strength' && min !== null && strengthValue !== null && strengthValue < min) {
        return `Strength is ${strengthValue}. Minimum allowed is ${min}.`;
    }

    if (hasMeasurementOneNotRecordedError(sample, index)) {
        return 'Measurement 1 is not recorded for this item code.';
    }

    const range = measurementOneRange.value;
    const value = numericSampleValue(sample.sample_values[index]);
    if (
        sample.check_item_key === 'measurement_1'
        && range !== null
        && value !== null
        && (value < range.min || value > range.max)
    ) {
        return `Measurement 1 is ${value}. Allowed range is ${range.min} to ${range.max}.`;
    }

    const limit = circumferenceDiffLimit.value;
    const diff = circumferenceDiff(sample, index);
    if (limit === null || diff === null || diff <= limit) {
        return undefined;
    }

    return `Circumference difference is ${diff.toFixed(3)}. Maximum allowed is ${limit}.`;
};
</script>

<template>
    <form @submit.prevent="submit">
        <TabletFormStepper
            v-if="isTabletMode"
            v-model="currentStep"
            :steps="tabletSteps"
            :next-disabled="nextStepDisabled"
            :next-disabled-message="nextStepDisabledMessage"
        />
        <fieldset :disabled="!hasTypes" class="m-0 min-w-0 border-0 p-0">
        <div v-show="!isTabletMode || currentStep === 0" class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
            <div class="p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Template</h3>
                <div v-if="!hasTypes" role="alert" class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                    No active welding checksheet types are available. Contact an administrator to restore the Welding configuration.
                </div>
                <div v-if="hasTypes" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Checksheet Type *</label>
                        <select v-model="form.checksheet_type_id" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                            <option v-for="type in types" :key="type.id" :value="type.id">{{ type.name }}</option>
                        </select>
                        <p v-if="form.errors.checksheet_type_id" class="mt-1 text-sm text-red-600">{{ form.errors.checksheet_type_id }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Item Code</label>
                        <select v-model="form.item_config_id" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                            <option :value="null">Custom item code</option>
                            <option v-for="config in itemConfigs" :key="config.id" :value="config.id">{{ config.item_code }}</option>
                        </select>
                    </div>

                    <div>
                        <TabletTextKeyboardField
                            v-if="isTabletMode"
                            id="welding-item-code"
                            v-model="form.item_code"
                            label="Item Code Text"
                            dialog-title="Item Code"
                            placeholder="Tap to enter code"
                            :error="form.errors.item_code"
                        />
                        <template v-else>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Item Code Text</label>
                            <input v-model="form.item_code" type="text" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                            <p v-if="form.errors.item_code" class="mt-1 text-sm text-red-600">{{ form.errors.item_code }}</p>
                        </template>
                    </div>

                    <div>
                        <TabletTextKeyboardField
                            v-if="isTabletMode"
                            id="welding-item-name"
                            v-model="form.item_name"
                            label="Item Name"
                            dialog-title="Item Name"
                            placeholder="Tap to enter item"
                        />
                        <template v-else>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Item Name</label>
                            <input v-model="form.item_name" type="text" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                        </template>
                    </div>
                </div>

                <div v-if="validationSummary.length" class="mt-4 rounded-md border border-blue-200 bg-blue-50 p-3 text-sm text-blue-800">
                    <span class="font-medium">Validation:</span>
                    {{ validationSummary.join(' | ') }}
                </div>
                <div v-else-if="needsItemCodeValidation" class="mt-4 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                    <span class="font-medium">Validation inactive:</span>
                    select a configured Diaphragm item code to apply the real-time sample checks.
                </div>
            </div>
        </div>

        <div v-show="!isTabletMode || currentStep === 1" class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
            <div class="p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Production Details</h3>
                <div v-if="isNextLetterDuplicate" class="mb-4 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                    <p class="font-medium">{{ jobNumberRequiredMessage }} {{ nextLetterLotChangeMessage }}</p>
                </div>
                <div v-if="isSameLetterNewRun" class="mb-4 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
                    Letter Code {{ props.sourceLetterCode || form.letter_code || 'N/A' }} will stay the same. Enter the new Job Order # for this run.
                </div>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Production Date *</label>
                        <input v-model="form.production_date" type="date" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                        <p v-if="form.errors.production_date" class="mt-1 text-sm text-red-600">{{ form.errors.production_date }}</p>
                    </div>
                    <div>
                        <TabletTextKeyboardField
                            v-if="isTabletMode"
                            id="welding-month-year"
                            v-model="form.month_year"
                            label="Month/Year"
                            dialog-title="Month/Year"
                            placeholder="Tap to enter month/year"
                        />
                        <template v-else>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Month/Year</label>
                            <input v-model="form.month_year" type="text" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                        </template>
                    </div>
                    <div>
                        <TabletTextKeyboardField
                            v-if="isTabletMode"
                            id="welding-machine-no"
                            v-model="form.machine_no"
                            label="Machine No."
                            dialog-title="Machine No."
                            placeholder="Tap to enter machine"
                        />
                        <template v-else>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Machine No.</label>
                            <input v-model="form.machine_no" type="text" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                        </template>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Letter Code</label>
                        <input
                            v-model="form.letter_code"
                            type="text"
                            class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"
                            :class="canAutoManageLetterCode ? 'bg-gray-50 text-gray-700' : ''"
                            :readonly="canAutoManageLetterCode"
                            :placeholder="isNextLetterDuplicate ? 'Assigned when saved' : undefined"
                        />
                        <p v-if="form.errors.letter_code" class="mt-1 text-sm text-red-600">{{ form.errors.letter_code }}</p>
                    </div>
                    <div>
                        <NumericKeypadField
                            v-if="isTabletMode"
                            id="welding-prod-qty"
                            :model-value="form.prod_qty ?? ''"
                            label="Job Order Quantity"
                            dialog-title="Production Quantity"
                            :decimal-places="0"
                            :error="form.errors.prod_qty"
                            @update:model-value="form.prod_qty = $event === '' ? null : Number($event)"
                        />
                        <template v-else>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Job Order Quantity</label>
                            <input
                                id="welding-prod-qty"
                                v-model="form.prod_qty"
                                type="number"
                                min="0"
                                class="w-full rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"
                                :class="form.errors.prod_qty ? 'border-red-500' : 'border-gray-300'"
                            />
                            <p v-if="form.errors.prod_qty" class="mt-1 text-sm text-red-600">{{ form.errors.prod_qty }}</p>
                        </template>
                    </div>
                    <div :class="isDuplicate ? 'rounded-md ring-2 ring-emerald-200 ring-offset-2' : ''">
                        <TabletTextKeyboardField
                            v-if="isTabletMode"
                            id="welding-job-number"
                            v-model="form.job_number"
                            :label="isNextLetterDuplicate ? 'Job Order # *' : 'Job Order #'"
                            dialog-title="Job Order #"
                            placeholder="Tap to enter job"
                            :error="form.errors.job_number"
                        />
                        <template v-else>
                            <label for="welding-job-number" class="block text-sm font-medium text-gray-700 mb-1">
                                {{ isNextLetterDuplicate ? 'Job Order # *' : 'Job Order #' }}
                            </label>
                            <input
                                id="welding-job-number"
                                v-model="form.job_number"
                                type="text"
                                :aria-required="isNextLetterDuplicate || undefined"
                                class="w-full rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"
                                :class="form.errors.job_number ? 'border-red-500' : 'border-gray-300'"
                            />
                            <p v-if="form.errors.job_number" class="mt-1 text-sm text-red-600">{{ form.errors.job_number }}</p>
                        </template>
                    </div>
                    <div>
                        <NumericKeypadField
                            v-if="isTabletMode"
                            id="welding-quantity"
                            :model-value="form.quantity ?? ''"
                            label="Lot Quantity"
                            dialog-title="Checksheet Quantity"
                            :decimal-places="0"
                            :error="form.errors.quantity"
                            @update:model-value="form.quantity = $event === '' ? null : Number($event)"
                        />
                        <template v-else>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Lot Quantity</label>
                            <input
                                v-model="form.quantity"
                                type="number"
                                min="0"
                                class="w-full rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"
                                :class="form.errors.quantity ? 'border-red-500' : 'border-gray-300'"
                            />
                            <p v-if="form.errors.quantity" class="mt-1 text-sm text-red-600">{{ form.errors.quantity }}</p>
                        </template>
                    </div>
                    <div>
                        <NumericKeypadField
                            v-if="isTabletMode"
                            id="welding-temperature"
                            :model-value="form.temperature ?? ''"
                            label="Temperature (C)"
                            dialog-title="Welding Temperature"
                            unit="C"
                            :decimal-places="2"
                            @update:model-value="form.temperature = $event === '' ? null : Number($event)"
                        />
                        <template v-else>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Temperature (C)</label>
                            <input v-model="form.temperature" type="number" step="0.01" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="selectedType?.material_fields?.length" v-show="!isTabletMode || currentStep === 1" class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
            <div class="p-6">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h3 class="text-lg font-medium text-gray-900">Material Fields</h3>
                    <button
                        v-if="!isEdit"
                        type="button"
                        class="inline-flex items-center rounded-md border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                        @click="clearMaterialFields"
                    >
                        Clear Fields
                    </button>
                </div>
                <p v-if="form.errors.material_fields" class="mb-4 text-sm text-red-600">{{ form.errors.material_fields }}</p>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div v-for="field in selectedType.material_fields" :key="field.key">
                        <TabletTextKeyboardField
                            v-if="isTabletMode"
                            :id="`welding-material-${field.key}`"
                            v-model="form.material_fields[field.key]"
                            :label="field.label"
                            :dialog-title="field.label"
                            placeholder="Tap to enter value"
                        />
                        <template v-else>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ field.label }}</label>
                            <input v-model="form.material_fields[field.key]" type="text" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <div v-show="!isTabletMode || currentStep === 2" class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
            <div class="p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Welding Samples</h3>
                <div v-if="form.errors.samples" class="mb-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    {{ form.errors.samples }}
                </div>
                <div v-if="needsItemCodeValidation" class="mb-4 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                    Sample textboxes will validate after a configured Diaphragm item code is selected.
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Check Item</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Requirement</th>
                                <th v-for="sampleIndex in 5" :key="sampleIndex" class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Sample {{ sampleIndex }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <tr v-for="(sample, rowIndex) in form.samples" :key="sample.check_item_key">
                                <td class="px-4 py-3 text-sm font-medium text-gray-900">{{ sample.check_item_label }}</td>
                                <td class="px-4 py-3 text-sm text-gray-500">{{ sampleRequirementText(sample) }}</td>
                                <td v-for="(_, index) in sample.sample_values" :key="index" class="px-4 py-3">
                                    <button
                                        v-if="isTabletMode && isNumericSampleInput(sample)"
                                        :id="sampleCellId(rowIndex, index)"
                                        type="button"
                                        class="flex min-h-[3.5rem] w-28 items-center justify-center rounded-md border px-2 text-center text-sm font-medium shadow-sm transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-1"
                                        :class="sampleButtonClass(sample, index)"
                                        :aria-invalid="hasSampleInputError(sample, index)"
                                        :title="sampleInputTitle(sample, index)"
                                        aria-haspopup="dialog"
                                        @click="openSampleKeypad(rowIndex, index)"
                                    >
                                        <span :class="sample.sample_values[index] ? 'text-gray-900' : 'text-gray-400'">
                                            {{ sample.sample_values[index] || 'Tap' }}
                                        </span>
                                    </button>
                                    <button
                                        v-else-if="isTabletMode && !isSampleInputDisabled(sample)"
                                        :id="sampleTextCellId(rowIndex, index)"
                                        type="button"
                                        class="flex min-h-[3.5rem] w-28 items-center justify-center rounded-md border px-2 text-center text-sm font-medium shadow-sm transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-1"
                                        :class="sampleButtonClass(sample, index)"
                                        :aria-invalid="hasSampleInputError(sample, index)"
                                        :title="sampleInputTitle(sample, index)"
                                        aria-haspopup="dialog"
                                        @click="openSampleTextKeyboard(rowIndex, index)"
                                    >
                                        <span :class="sample.sample_values[index] ? 'text-gray-900' : 'text-gray-400'">
                                            {{ sample.sample_values[index] || 'Tap' }}
                                        </span>
                                    </button>
                                    <input
                                        v-else
                                        v-model="sample.sample_values[index]"
                                        type="text"
                                        class="w-24 rounded-md shadow-sm sm:text-sm text-center"
                                        :class="sampleInputClass(sample, index)"
                                        :disabled="isSampleInputDisabled(sample)"
                                        :aria-invalid="hasSampleInputError(sample, index)"
                                        :title="sampleInputTitle(sample, index)"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <NumericKeypadDialog
                    :show="isTabletMode && showSampleKeypad"
                    :model-value="activeSampleValue"
                    :title="activeSampleTitle"
                    :unit="activeSampleUnit"
                    :decimal-places="3"
                    :max-integer-digits="18"
                    :show-next="Boolean(nextSampleCell)"
                    next-label="Next Sample"
                    :session-key="activeSampleKeypad?.sessionKey || ''"
                    @close="closeSampleKeypad"
                    @closed="restoreSampleFocus"
                    @confirm="confirmSampleValue"
                    @confirm-next="confirmSampleValueAndOpenNext"
                />
                <TabletTextKeyboardDialog
                    :show="isTabletMode && showSampleTextKeyboard"
                    :model-value="activeSampleTextValue"
                    :title="activeSampleTextTitle"
                    :session-key="activeSampleTextKeyboard?.sessionKey || ''"
                    @close="closeSampleTextKeyboard"
                    @closed="restoreSampleFocus"
                    @confirm="confirmSampleTextValue"
                />
            </div>
        </div>

        <div v-show="!isTabletMode || currentStep === 3" class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
            <div class="p-6">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Personnel & Remarks</h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Operator</label>
                        <select v-model="form.operator_id" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                            <option :value="null">Select operator</option>
                            <option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option>
                        </select>
                        <TabletTextKeyboardField
                            v-if="isTabletMode"
                            id="welding-operator-raw"
                            v-model="form.operator_name_raw"
                            label="Raw Operator Name"
                            dialog-title="Raw Operator Name"
                            placeholder="Tap to enter operator"
                            class="mt-2"
                            @blur="normalizeOperatorNameRaw"
                        />
                        <input
                            v-else
                            v-model="form.operator_name_raw"
                            type="text"
                            placeholder="Raw operator name"
                            class="mt-2 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"
                            @blur="normalizeOperatorNameRaw"
                            @change="normalizeOperatorNameRaw"
                            @keyup.enter="normalizeOperatorNameRaw"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Technician</label>
                        <select v-model="form.technician_id" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                            <option :value="null">Select technician</option>
                            <option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option>
                        </select>
                        <TabletTextKeyboardField
                            v-if="isTabletMode"
                            id="welding-technician-raw"
                            v-model="form.technician_name_raw"
                            label="Raw Technician Name"
                            dialog-title="Raw Technician Name"
                            placeholder="Tap to enter technician"
                            class="mt-2"
                            @blur="normalizeTechnicianNameRaw"
                        />
                        <input
                            v-else
                            v-model="form.technician_name_raw"
                            type="text"
                            placeholder="Raw technician name"
                            class="mt-2 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"
                            @blur="normalizeTechnicianNameRaw"
                            @change="normalizeTechnicianNameRaw"
                            @keyup.enter="normalizeTechnicianNameRaw"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Checked By</label>
                        <select v-model="form.checked_by_id" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                            <option :value="null">Select checker</option>
                            <option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option>
                        </select>
                        <TabletTextKeyboardField
                            v-if="isTabletMode"
                            id="welding-checked-by-raw"
                            v-model="form.checked_by_name_raw"
                            label="Raw Checker Name"
                            dialog-title="Raw Checker Name"
                            placeholder="Tap to enter checker"
                            class="mt-2"
                        />
                        <input v-else v-model="form.checked_by_name_raw" type="text" placeholder="Raw checker name" class="mt-2 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm" />
                    </div>
                    <div class="md:col-span-3">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Remarks</label>
                        <textarea v-model="form.remarks" rows="3" class="w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"></textarea>
                    </div>
                </div>
            </div>
        </div>
        </fieldset>

        <div v-show="!isTabletMode || currentStep === 3" class="flex justify-end space-x-4">
            <Link :href="route('welding-checksheets.index')" class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                Cancel
            </Link>
            <button type="submit" :disabled="form.processing || !hasTypes" class="px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-sm text-white uppercase tracking-widest hover:bg-indigo-700 disabled:opacity-50">
                {{ submitLabel }}
            </button>
        </div>
    </form>
</template>

<style scoped>
.sample-input-invalid {
    border-color: rgb(239 68 68) !important;
    background-color: rgb(254 242 242);
    color: rgb(127 29 29);
}

.sample-input-invalid:focus {
    border-color: rgb(239 68 68) !important;
    box-shadow: 0 0 0 1px rgb(239 68 68);
}
</style>
