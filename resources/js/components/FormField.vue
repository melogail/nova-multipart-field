<template>
  <DefaultField
    :field="field"
    :errors="errors"
    :show-help-text="showHelpText"
    :full-width-content="fullWidthContent"
  >
    <template #field>
      <div class="space-y-3">
        <ul
          v-if="keptExistingPaths.length > 0"
          class="flex flex-wrap items-start gap-x-6 gap-y-6"
        >
          <li
            v-for="(path, index) in keptExistingPaths"
            :key="'existing-' + path"
            class="m-1 flex w-28 flex-col items-center gap-1.5 rounded-lg border border-gray-200 bg-white p-2 shadow-sm dark:border-gray-700 dark:bg-gray-900/50"
          >
            <div
              class="multipart-field-thumb rounded border border-gray-200 bg-gray-50 dark:border-gray-600 dark:bg-gray-950"
            >
              <img
                v-if="existingPreviewUrlAt(index)"
                :src="existingPreviewUrlAt(index)"
                :alt="basename(path)"
              />
              <div
                v-else
                class="multipart-field-thumb__placeholder text-[10px] font-semibold leading-tight text-gray-500 dark:text-gray-400"
              >
                {{ fileExtension(basename(path)) }}
              </div>
            </div>
            <div class="w-full min-w-0 text-center">
              <p class="text-[11px] font-medium leading-tight text-gray-900 dark:text-gray-100" :title="basename(path)">
                {{ ellipsisFileName(basename(path)) }}
              </p>
              <p class="text-[10px] text-gray-500 dark:text-gray-400">Saved</p>
            </div>
            <button
              type="button"
              class="w-full rounded px-1.5 py-1 text-[10px] font-medium text-red-600 hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500 dark:text-red-400 dark:hover:bg-red-500/10"
              :disabled="isReadonly"
              @click.stop="removeExistingAt(index)"
            >
              Remove
            </button>
          </li>
        </ul>

        <input
          :id="field.attribute"
          ref="fileInput"
          type="file"
          class="hidden"
          multiple
          :accept="acceptAttribute"
          :disabled="isReadonly"
          @change="onInputChange"
        />

        <div
          class="rounded-lg border border-dashed p-6 text-center transition-colors"
          :class="dropZoneClassList"
          @click="onZoneClick"
          @dragover.prevent="onDragOver"
          @dragleave.prevent="onDragLeave"
          @drop.prevent="onDrop"
        >
          <p class="text-sm font-medium text-gray-900 dark:text-gray-100">
            {{ isReadonly ? field.name : 'Drag files here or click to browse' }}
          </p>
          <p v-if="acceptAttribute" class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Accepted: {{ acceptAttribute }}
          </p>
        </div>

        <ul
          v-if="selectedFiles.length > 0"
          class="flex flex-wrap items-start gap-3"
        >
          <li
            v-for="(file, index) in selectedFiles"
            :key="fileKey(file)"
            class="flex w-28 flex-col items-center gap-1.5 rounded-lg border border-gray-200 bg-white p-2 shadow-sm dark:border-gray-700 dark:bg-gray-900/50"
          >
            <div
              class="multipart-field-thumb rounded border border-gray-200 bg-gray-50 dark:border-gray-600 dark:bg-gray-950"
            >
              <img
                v-if="previewUrlFor(file)"
                :src="previewUrlFor(file)"
                :alt="file.name"
              />
              <div
                v-else
                class="multipart-field-thumb__placeholder text-[10px] font-semibold leading-tight text-gray-500 dark:text-gray-400"
              >
                {{ fileExtension(file.name) }}
              </div>
            </div>
            <div class="w-full min-w-0 text-center">
              <p class="text-[11px] font-medium leading-tight text-gray-900 dark:text-gray-100" :title="file.name">
                {{ ellipsisFileName(file.name) }}
              </p>
              <p class="text-[10px] text-gray-500 dark:text-gray-400">{{ formatFileSize(file.size) }}</p>
            </div>
            <button
              type="button"
              class="w-full rounded px-1.5 py-1 text-[10px] font-medium text-red-600 hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500 dark:text-red-400 dark:hover:bg-red-500/10"
              :disabled="isReadonly"
              @click.stop="removeFile(index)"
            >
              Remove
            </button>
          </li>
        </ul>
      </div>
    </template>
  </DefaultField>
</template>

<script>
import { FormField, HandlesValidationErrors } from 'laravel-nova'

export default {
  mixins: [FormField, HandlesValidationErrors],

  props: ['resourceName', 'resourceId', 'field'],

  data() {
    return {
      selectedFiles: [],
      keptExistingPaths: [],
      existingPreviewUrls: [],
      isDragging: false,
      previewUrlByKey: {},
    }
  },

  computed: {
    acceptAttribute() {
      return this.field.accept || ''
    },

    dropZoneClassList() {
      const classes = [...this.errorClasses]

      if (this.isReadonly) {
        classes.push('cursor-not-allowed opacity-60')
      } else {
        classes.push('cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-900')
      }

      if (this.isDragging && !this.isReadonly) {
        classes.push('border-blue-500 bg-blue-50 ring-2 ring-blue-500 dark:bg-blue-500/10')
      } else {
        classes.push('border-gray-300 dark:border-gray-600')
      }

      return classes
    },
  },

  beforeUnmount() {
    this.revokeAllPreviewUrls()
  },

  methods: {
    basename(path) {
      const parts = String(path).split('/')

      return parts[parts.length - 1] || path
    },

    /**
     * Short label: first and last characters with "..." in the middle; keeps the file extension visible when present.
     */
    ellipsisFileName(name, headChars = 10, tailChars = 6) {
      const s = String(name ?? '')
      if (s.length <= headChars + tailChars + 3) {
        return s
      }

      const lastDot = s.lastIndexOf('.')
      const hasExt = lastDot > 0 && lastDot < s.length - 1

      if (hasExt) {
        const base = s.slice(0, lastDot)
        const ext = s.slice(lastDot)
        if (base.length <= headChars + tailChars) {
          return s
        }

        const h = Math.max(4, headChars - 2)
        const t = Math.max(3, tailChars - 2)

        return `${base.slice(0, h)}...${base.slice(-t)}${ext}`
      }

      return `${s.slice(0, headChars)}...${s.slice(-tailChars)}`
    },

    syncExistingFromField() {
      const raw = this.field.value
      let paths = []
      if (Array.isArray(raw)) {
        paths = raw.filter((p) => typeof p === 'string' && p !== '')
      } else if (typeof raw === 'string' && raw !== '') {
        paths = [raw]
      }

      this.keptExistingPaths = [...paths]

      const previews = Array.isArray(this.field.previewUrls) ? this.field.previewUrls : []
      this.existingPreviewUrls = paths.map((_, i) => (typeof previews[i] === 'string' && previews[i] !== '' ? previews[i] : null))
    },

    existingPreviewUrlAt(index) {
      return this.existingPreviewUrls[index] || null
    },

    fileKey(file) {
      return `${file.name}-${file.size}-${file.lastModified}`
    },

    previewUrlFor(file) {
      return this.previewUrlByKey[this.fileKey(file)] || null
    },

    formatFileSize(bytes) {
      if (bytes === 0) {
        return '0 B'
      }
      const k = 1024
      const sizes = ['B', 'KB', 'MB', 'GB']
      const i = Math.floor(Math.log(bytes) / Math.log(k))

      return `${parseFloat((bytes / Math.pow(k, i)).toFixed(1))} ${sizes[i]}`
    },

    fileExtension(name) {
      const parts = name.split('.')
      if (parts.length < 2) {
        return 'FILE'
      }

      return parts.pop().toUpperCase().slice(0, 4)
    },

    revokeAllPreviewUrls() {
      Object.values(this.previewUrlByKey).forEach((url) => {
        URL.revokeObjectURL(url)
      })
      this.previewUrlByKey = {}
    },

    emitTotalCount() {
      const n = this.keptExistingPaths.length + this.selectedFiles.length
      this.emitFieldValueChange(this.fieldAttribute, n)
    },

    addFiles(fileList) {
      if (this.isReadonly || !fileList || fileList.length === 0) {
        return
      }

      const existing = new Set(this.selectedFiles.map((f) => this.fileKey(f)))
      const nextPreview = { ...this.previewUrlByKey }

      Array.from(fileList).forEach((file) => {
        const key = this.fileKey(file)
        if (existing.has(key)) {
          return
        }
        existing.add(key)
        this.selectedFiles.push(file)
        if (file.type.startsWith('image/')) {
          nextPreview[key] = URL.createObjectURL(file)
        }
      })

      this.previewUrlByKey = nextPreview
      this.emitTotalCount()
      this.$emit('field-changed')
    },

    removeExistingAt(index) {
      if (this.isReadonly) {
        return
      }

      this.keptExistingPaths.splice(index, 1)
      this.existingPreviewUrls.splice(index, 1)
      this.emitTotalCount()
      this.$emit('field-changed')
    },

    removeFile(index) {
      if (this.isReadonly) {
        return
      }

      const file = this.selectedFiles[index]
      if (!file) {
        return
      }

      const key = this.fileKey(file)
      if (this.previewUrlByKey[key]) {
        URL.revokeObjectURL(this.previewUrlByKey[key])
        const { [key]: _removed, ...rest } = this.previewUrlByKey
        this.previewUrlByKey = rest
      }

      this.selectedFiles.splice(index, 1)
      this.emitTotalCount()
      this.$emit('field-changed')
    },

    onZoneClick() {
      if (this.isReadonly) {
        return
      }
      this.$refs.fileInput?.click()
    },

    onInputChange(event) {
      const input = event.target
      this.addFiles(input.files)
      input.value = ''
    },

    onDragOver() {
      if (this.isReadonly) {
        return
      }
      this.isDragging = true
    },

    onDragLeave() {
      this.isDragging = false
    },

    onDrop(event) {
      this.isDragging = false
      if (this.isReadonly) {
        return
      }
      this.addFiles(event.dataTransfer.files)
    },

    setInitialValue() {
      this.value = ''
      this.selectedFiles = []
      this.revokeAllPreviewUrls()
      this.syncExistingFromField()
      this.emitTotalCount()
    },

    fill(formData) {
      if (!this.isVisible) {
        return
      }

      const existingKey = `${this.fieldAttribute}_existing`
      formData.append(existingKey, JSON.stringify(this.keptExistingPaths))

      const key = `${this.fieldAttribute}[]`
      this.selectedFiles.forEach((file) => {
        formData.append(key, file)
      })
    },
  },
}
</script>
