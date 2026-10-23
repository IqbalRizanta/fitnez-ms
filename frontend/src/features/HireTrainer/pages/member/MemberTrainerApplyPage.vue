<template>
  <WorkspaceLayout
    role="member"
    sidebar-title="Member"
    title="Apply as Trainer"
    subtitle="Complete the form to apply as a trainer"
    :sidebar-items="memberSidebarItems"
  >
    <div class="content-card">
      <form @submit.prevent="onSubmit" class="form-grid">
        <div class="form-field">
          <label class="form-label">Area of Expertise / Specialization</label>
          <select
            v-model="specialization"
            v-bind="specializationProps"
            class="form-input"
            :class="{ 'input-error': errors.specialization }"
          >
            <option value="">Select area of expertise...</option>
            <option value="Yoga">Yoga</option>
            <option value="Aerobics">Aerobics</option>
            <option value="Strength Training">Strength Training</option>
            <option value="Mobility">Mobility</option>
            <option value="HIIT">HIIT</option>
            <option value="Functional Fitness">Functional Fitness</option>
            <option value="General Fitness">General Fitness</option>
          </select>
          <p v-if="errors.specialization" class="field-error">{{ errors.specialization }}</p>
          <p v-else class="text-muted" style="font-size: 0.875rem; margin-top: 0.5rem">
            Select your primary area of expertise
          </p>
        </div>

        <div class="form-field">
          <label class="form-label">Experience (Years)</label>
          <input
            v-model.number="experience_years"
            v-bind="experience_yearsProps"
            type="number"
            min="0"
            max="50"
            placeholder="Example: 5"
            class="form-input"
            :class="{ 'input-error': errors.experience_years }"
          />
          <p v-if="errors.experience_years" class="field-error">{{ errors.experience_years }}</p>
          <p v-else class="text-muted" style="font-size: 0.875rem; margin-top: 0.5rem">
            How many years of experience do you have as a trainer?
          </p>
        </div>

        <div class="form-field">
          <label class="form-label">Upload CV (PDF)</label>
          <input
            type="file"
            accept=".pdf"
            @change="onCvChange"
            class="form-input"
            :class="{ 'input-error': cvError }"
          />
          <p v-if="cvError" class="field-error">{{ cvError }}</p>
          <p v-else-if="cvFile" class="text-muted" style="font-size: 0.875rem; margin-top: 0.5rem">
            Selected file: {{ cvFile.name }}
          </p>
        </div>

        <div class="form-field">
          <label class="form-label">Upload Certificate (PDF)</label>
          <input
            type="file"
            accept=".pdf"
            @change="onCertificateChange"
            class="form-input"
            :class="{ 'input-error': certificateError }"
          />
          <p v-if="certificateError" class="field-error">{{ certificateError }}</p>
          <p
            v-else-if="certificateFile"
            class="text-muted"
            style="font-size: 0.875rem; margin-top: 0.5rem"
          >
            Selected file: {{ certificateFile.name }}
          </p>
        </div>

        <p v-if="success" class="alert alert-success">
          Application successfully sent! Admin will review your application.
        </p>

        <div class="form-actions">
          <button
            type="button"
            class="button button-ghost"
            @click="$router.push('/member/hire-trainer')"
          >
            Back
          </button>
          <button type="submit" class="button button-primary" :disabled="isSubmitting">
            {{ isSubmitting ? 'Sending...' : 'Submit Application' }}
          </button>
        </div>
      </form>
    </div>
  </WorkspaceLayout>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { z } from 'zod'
import { trainerApplicationApi } from '@/features/HireTrainer/api/trainerApplicationApi'
import WorkspaceLayout from '@/shared/components/layout/WorkspaceLayout.vue'
import { memberSidebarItems } from '@/shared/components/layout/sidebarItems'

const MAX_FILE_SIZE = 5 * 1024 * 1024
const success = ref(false)
const cvFile = ref<File | null>(null)
const certificateFile = ref<File | null>(null)
const cvError = ref('')
const certificateError = ref('')

const schema = toTypedSchema(
  z.object({
    specialization: z.string().min(1, 'Select your area of expertise.'),
    experience_years: z
      .number({ invalid_type_error: 'Enter years of experience.' })
      .min(0, 'Cannot be negative.'),
  }),
)

const { handleSubmit, errors, isSubmitting, setFieldError, resetForm, defineField } = useForm({
  validationSchema: schema,
  initialValues: {
    specialization: '',
    experience_years: 0,
  },
})

const [specialization, specializationProps] = defineField('specialization')
const [experience_years, experience_yearsProps] = defineField('experience_years')

function validateFile(file: File | null): string {
  if (!file) return ''
  if (file.type !== 'application/pdf') return 'Only PDF files are allowed.'
  if (file.size > MAX_FILE_SIZE) return 'Maximum file size is 5 MB.'
  return ''
}

function onCvChange(event: Event) {
  const target = event.target as HTMLInputElement
  const file = target.files?.[0] || null
  cvFile.value = file
  cvError.value = validateFile(file)
  if (cvError.value) cvFile.value = null
}

function onCertificateChange(event: Event) {
  const target = event.target as HTMLInputElement
  const file = target.files?.[0] || null
  certificateFile.value = file
  certificateError.value = validateFile(file)
  if (certificateError.value) certificateFile.value = null
}

const onSubmit = handleSubmit(async (formValues) => {
  if (!cvFile.value || !certificateFile.value) {
    setFieldError('specialization', 'Please upload CV and Certificate.')
    return
  }

  try {
    await trainerApplicationApi.submit(
      cvFile.value,
      certificateFile.value,
      formValues.specialization,
      formValues.experience_years,
    )
    success.value = true
    cvFile.value = null
    certificateFile.value = null
    cvError.value = ''
    certificateError.value = ''
    resetForm()
  } catch (e: any) {
    setFieldError('specialization', e?.message || 'Failed to submit application.')
  }
})
</script>

<style scoped>
.content-card {
  background: white;
  border-radius: 12px;
  padding: 2rem;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
}

.form-grid {
  display: grid;
  gap: 1.5rem;
}

.form-field {
  display: flex;
  flex-direction: column;
}

.form-label {
  font-weight: 500;
  margin-bottom: 0.5rem;
  color: #333;
}

.form-input {
  padding: 0.75rem;
  border: 1px solid #ddd;
  border-radius: 8px;
  font-size: 1rem;
}

.form-input:focus {
  outline: none;
  border-color: #4a90e2;
}

.form-actions {
  display: flex;
  gap: 1rem;
  justify-content: flex-end;
}

.button {
  padding: 0.75rem 1.5rem;
  border-radius: 8px;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s;
}

.button-primary {
  background: #4a90e2;
  color: white;
  border: none;
}

.button-primary:hover:not(:disabled) {
  background: #357abd;
}

.button-primary:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.button-ghost {
  background: transparent;
  color: #666;
  border: 1px solid #ddd;
}

.button-ghost:hover {
  background: #f5f5f5;
}

.alert {
  padding: 1rem;
  border-radius: 8px;
  font-size: 0.875rem;
}

.alert-error {
  background: #fee;
  color: #c33;
  border: 1px solid #fcc;
}

.alert-success {
  background: #efe;
  color: #3c3;
  border: 1px solid #cfc;
}

.text-muted {
  color: #666;
}
.input-error {
  border-color: #e53e3e !important;
}
.field-error {
  color: #e53e3e;
  font-size: 0.75rem;
  margin-top: 0.25rem;
}

.member-apply-summary {
  background: #ffffff;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 1.25rem;
  box-shadow: 0 18px 45px rgba(15, 23, 42, 0.06);
  display: grid;
  gap: 1rem;
  grid-template-columns: minmax(0, 1fr) minmax(260px, 0.7fr);
  margin-bottom: 1.25rem;
  padding: 1.25rem;
}

.member-apply-summary h2 {
  color: #0f172a;
  font-size: 1.35rem;
  font-weight: 950;
  margin: 0.25rem 0 0;
}

.summary-grid {
  display: grid;
  gap: 0.65rem;
}

.summary-grid span {
  background: #f8fafc;
  border: 1px solid rgba(15, 23, 42, 0.06);
  border-radius: 0.9rem;
  color: #0f172a;
  font-size: 0.85rem;
  font-weight: 900;
  padding: 0.8rem;
}

@media (max-width: 800px) {
  .member-apply-summary {
    grid-template-columns: 1fr;
  }
}
</style>
