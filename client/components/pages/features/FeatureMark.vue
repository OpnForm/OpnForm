<template>
  <svg class="shrink-0 text-blue-600" viewBox="0 0 40 30" aria-hidden="true" fill="currentColor">
    <path :d="marks[mark] || marks.studio" />
  </svg>
</template>

<script setup>
defineProps({ mark: { type: String, required: true } })

const marks = {
  summit: 'M1 27 15 3l5 8-10 16zm13 0L28 3l12 24h-8l-5-10-5 10z',
  tide: 'M0 10Q7 0 18 7T40 5v8q-8 9-20 2T0 18zm0 12q8-10 19-3t21-2v7q-8 9-20 2T0 30z',
  kiln: 'M2 3h12v24H2zm14 12A12 12 0 0 1 28 3h10L26 15 38 27H28q-12 0-12-12',
  studio: 'M1 26 10 4h9l-9 22zm12 0 9-22h9l-9 22zm12 0 9-22h6l-9 22z',
  festival: 'M1 12h6v9H1zm8-8h6v22H9zm8 4h6v14h-6zm8-6h6v26h-6zm8 8h6v10h-6z',
  garden: 'M2 3q18 0 18 24Q2 26 2 3m20 23Q20 5 38 1q0 22-16 25',
  lab: 'M1 15 14 2l6 6-7 7 7 7-6 6zm38 0L26 2l-6 6 7 7-7 7 6 6z',
  observatory: 'M20 0l4 10 14 5-14 5-4 10-5-10L2 15l13-5z',
  gallery: 'M2 28V12a10 10 0 0 1 20 0v16h-9V12a1 1 0 0 0-2 0v16Zm23 0V12q0-9 13-9v25Z',
  book: 'M1 3q10 0 17 6v20Q11 23 1 23ZM39 3q-10 0-17 6v20q7-6 17-6Z',
  sun: 'M3 19a17 17 0 0 1 34 0ZM2 22h36v5H2Z',
  circle: 'M2 15a13 13 0 1 0 26 0 13 13 0 1 0-26 0m28-8h8v16h-8z',
  cube: 'M2 8 20 0l18 8-18 8zm0 4 16 7v11L2 23zm36 0-16 7v11l16-7z',
  bridge: 'M2 26V9L19 1v25h-6V11l-5 3v12zm20 0V3l16 7v16h-6V14l-4-2v14z',
  petal: 'M19 11a7 7 0 1 0-7 7h7zm3-1a7 7 0 1 1 7 7h-7zM20 21q-12-5-12 8h24q0-13-12-8z',
}
</script>
