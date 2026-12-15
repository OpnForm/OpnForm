<template>
  <div class="wrap-anywhere">
    <section class="bg-white">
      <div class="relative">
        <div class="py-14 sm:py-28 px-4 sm:px-8 lg:px-12 relative z-2">
          <div class="max-w-3xl mx-auto text-center">
            <div class="flex items-center justify-center gap-4">
              <div
                class="h-16 w-16 rounded-2xl bg-blue-500! shadow-sm flex items-center justify-center"
              >
                <img
                  src="/img/logo.svg"
                  alt="OpnForm"
                  class="h-9 w-9 filter-[sepia(1)_brightness(2)_saturate(0)]"
                />
              </div>
              <div
                class="text-xs leading-4 font-medium tracking-[4%] text-gray-400 px-2 py-1"
              >
                VS
              </div>
              <div
                class="h-16 w-16 rounded-2xl flex items-center justify-center"
              >
                <Icon :name="competitorIcon" :class="competitorIconClass" class="h-16 w-16" />
              </div>
            </div>

            <h1
              class="mt-12 sm:mt-16 text-4xl sm:text-[56px] sm:leading-16 tracking-[-1%] font-semibold text-gray-950"
            >
              {{ heroTitle }}
            </h1>
            <p
              class="my-8 text-lg sm:text-xl leading-7 tracking-[-1.5%] sm:leading-8 font-normal text-gray-600"
            >
              <slot name="hero-subtitle">
                {{ publicCopy('comparisonHeroFreeForms') }}
              </slot>
            </p>

            <div
              class="flex flex-col sm:flex-row items-center justify-center gap-4"
            >
              <UButton
                size="lg"
                :to="publicPath({
                  name: authenticated ? 'forms-create' : 'forms-create-guest',
                })"
                trailing-icon="i-heroicons-arrow-up-right-20-solid"
                :label="publicCopy('createFreeAccount')"
                class="w-fit pl-4 pr-3.5 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
              />
              <UButton
                v-if="resolvedHeroSecondaryCtaTo"
                size="lg"
                variant="outline"
                :to="resolvedHeroSecondaryCtaTo"
                :label="resolvedHeroSecondaryCtaLabel"
                :ui="{ label: 'whitespace-normal wrap-anywhere' }"
                class="w-fit max-w-full justify-center px-4 py-2.5 rounded-[12px] text-center text-base leading-7 tracking-[-1.1%] font-medium"
              />
            </div>
          </div>
        </div>
        <div
          class="w-full h-full bg-linear-to-b from-white from-40% via-blue-50 via-65% to-white to-90% absolute inset-0"
        ></div>
      </div>
      <div class="relative">
        <div class="pt-1 pb-14 sm:pb-24 px-4 sm:px-8 lg:px-12 relative z-2">
          <div class="max-w-3xl mx-auto text-center">
            <h2
              class="text-2xl leading-8 font-semibold tracking-[-0.5%] text-gray-950"
            >
              {{ publicCopy('seeTheDifferenceTryItLive') }}
            </h2>
            <p
              class="mt-4 text-base tracking-[-1.1%] font-medium leading-8 text-gray-600"
            >
              {{ publicCopy('compareWithInteractiveDemo', { competitor: competitorName }) }}
            </p>
          </div>
          <LiveDemo
            class="mt-12"
            variant="comparison"
            :competitor-name="competitorName"
            :import-source="heroImportSource"
          />
        </div>
        <div
          class="w-full h-full bg-linear-to-b from-white from-50% via-blue-50 via-70% to-white to-90% absolute inset-0"
        ></div>
      </div>
    </section>

    <section class="py-14 sm:py-28 px-4 sm:px-8 lg:px-12 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-2xl mx-auto text-center">
          <h2
            class="text-4xl sm:text-5xl sm:leading-14 font-semibold tracking-[-1%] text-gray-950"
          >
            {{ resolvedPlanComparisonTitleLines[0] }}
            <br v-if="resolvedPlanComparisonTitleLines.length > 1" />
            {{ resolvedPlanComparisonTitleLines[1] }}
          </h2>
          <p
            class="mt-4 text-base tracking-[-1.1%] font-medium leading-8 text-gray-600"
          >
            {{ resolvedPlanComparisonSubtitle }}
          </p>
        </div>

        <div class="mt-12 sm:mt-16">
          <div class="grid gap-4 md:hidden">
            <div
              v-for="row in freePlanComparison"
              :key="row.label"
              class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm"
            >
              <div class="border-b border-gray-100 bg-gray-50 px-5 py-4 text-sm font-semibold leading-5 text-gray-950">
                {{ row.label }}
              </div>
              <div class="divide-y divide-gray-100">
                <div class="flex items-start justify-between gap-4 px-5 py-4">
                  <div class="flex min-w-0 items-center gap-2">
                    <img src="/img/logo.svg" alt="OpnForm" class="h-6 w-6 shrink-0" />
                    <span class="text-sm font-semibold leading-5 text-gray-950">
                      OpnForm
                    </span>
                  </div>
                  <div class="flex justify-end text-right text-sm font-medium leading-5 text-gray-700">
                    <UIcon
                      v-if="isYesCell(row.cells[0])"
                      name="i-heroicons-check"
                      class="h-5 w-5 text-green-500"
                    />
                    <UIcon
                      v-else-if="isNoCell(row.cells[0])"
                      name="i-heroicons-x-mark"
                      class="h-5 w-5 text-red-500"
                    />
                    <span v-else>
                      {{ row.cells[0] }}
                    </span>
                  </div>
                </div>
                <div class="flex items-start justify-between gap-4 px-5 py-4">
                  <div class="flex min-w-0 items-center gap-2">
                    <Icon
                      :name="competitorIcon"
                      :class="competitorIconClass"
                      class="h-6 w-6 shrink-0"
                    />
                    <span class="text-sm font-semibold leading-5 text-gray-950">
                      {{ competitorName }}
                    </span>
                  </div>
                  <div class="flex justify-end text-right text-sm font-medium leading-5 text-gray-700">
                    <UIcon
                      v-if="isYesCell(row.cells[1])"
                      name="i-heroicons-check"
                      class="h-5 w-5 text-green-500"
                    />
                    <UIcon
                      v-else-if="isNoCell(row.cells[1])"
                      name="i-heroicons-x-mark"
                      class="h-5 w-5 text-red-500"
                    />
                    <span v-else>
                      {{ row.cells[1] }}
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="hidden grid-cols-12 items-start md:grid">
            <div class="col-span-12 md:col-span-4 pb-8">
              <div class="h-20 hidden md:block" />
              <div
                v-for="(row, idx) in freePlanComparison"
                :key="row.label"
                class="px-8 py-4 text-base leading-8 tracking-[-1.1%] font-medium text-gray-950 rounded-l-[12px]"
                :class="idx % 2 === 0 ? 'bg-gray-50' : 'bg-white'"
              >
                {{ row.label }}
              </div>
            </div>

            <div class="col-span-12 md:col-span-4">
              <div
                class="rounded-[24px] pb-8 border-2 border-blue-500 bg-white shadow-sm overflow-hidden"
              >
                <div class="h-20 px-6 flex items-center justify-center gap-2">
                  <img src="/img/logo.svg" alt="OpnForm" class="h-9 w-9" />
                  <div class="text-lg font-semibold text-gray-950">
                    OpnForm
                    <span
                      class="ml-3 text-gray-600 text-base leading-8 tracking-[-1.1%] font-medium"
                      >({{ planLabel(opnformPlanLabel) }})</span
                    >
                  </div>
                </div>
                <div
                  v-for="(row, idx) in freePlanComparison"
                  :key="row.label"
                  class="px-6 py-4 text-base leading-8 tracking-[-1.1%] font-medium text-gray-950"
                  :class="idx % 2 === 0 ? 'bg-gray-50' : 'bg-white'"
                >
                  <div class="flex items-center justify-start gap-2">
                    <UIcon
                      v-if="isYesCell(row.cells[0])"
                      name="i-heroicons-check"
                      class="h-6 w-6 text-green-500"
                    />
                    <UIcon
                      v-else-if="isNoCell(row.cells[0])"
                      name="i-heroicons-x-mark"
                      class="h-6 w-6 text-red-500"
                    />
                    <span v-else>
                      {{ row.cells[0] }}
                    </span>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-span-12 md:col-span-4 pb-8">
              <div class="h-20 flex items-center justify-center gap-2">
                <Icon :name="competitorIcon" :class="competitorIconClass" class="h-8 w-8" />
                <div class="text-lg font-semibold text-gray-950">
                  {{ competitorName }}
                  <span
                    class="ml-3 text-gray-600 text-base leading-8 tracking-[-1.1%] font-medium"
                    >({{ planLabel(competitorPlanLabel) }})</span
                  >
                </div>
              </div>
              <div
                v-for="(row, idx) in freePlanComparison"
                :key="row.label"
                class="px-6 py-4 text-base leading-8 tracking-[-1.1%] font-medium text-gray-600 rounded-r-[12px]"
                :class="idx % 2 === 0 ? 'bg-gray-50' : 'bg-white'"
              >
                <div class="flex items-center justify-start gap-2">
                  <UIcon
                    v-if="isYesCell(row.cells[1])"
                    name="i-heroicons-check"
                    class="h-6 w-6 text-green-500"
                  />
                  <UIcon
                    v-else-if="isNoCell(row.cells[1])"
                    name="i-heroicons-x-mark"
                    class="h-6 w-6 text-red-500"
                  />
                  <span v-else>
                    {{ row.cells[1] }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="mt-12 sm:mt-16 flex justify-center items-center">
          <UButton
            size="lg"
            :to="publicPath({
              name: authenticated ? 'forms-create' : 'forms-create-guest',
            })"
            trailing-icon="i-heroicons-arrow-up-right-20-solid"
            :label="publicCopy('getStartedItSFree')"
            class="pl-4 pr-3.5 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
          />
        </div>
      </div>
    </section>

    <section class="py-14 sm:py-28 px-4 sm:px-8 lg:px-12 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-2xl mx-auto text-center">
          <h2
            class="text-4xl sm:text-5xl sm:leading-14 font-semibold tracking-[-1%] text-gray-950"
          >
            {{ switchSectionTitle }}
          </h2>
          <p
            class="mt-4 text-base tracking-[-1.1%] font-medium leading-8 text-gray-600"
          >
            {{ competitorName }} {{ publicCopy('isBeautifulButOpnformIsPowerfulOpen') }}
          </p>
        </div>

        <div class="mt-12 sm:mt-16 grid gap-8 md:grid-cols-2 lg:grid-cols-3">
          <div
            v-for="item in switchReasons"
            :key="item.title"
            class="rounded-3xl border border-gray-200 bg-gray-50 p-8"
          >
            <div
              class="rounded-[20px] bg-white h-16 w-16 flex items-center justify-center shadow-sm"
            >
              <UIcon :name="item.icon" class="h-8 w-8 text-blue-600" />
            </div>

            <div class="mt-8 text-xl leading-7 font-semibold text-gray-950">
              {{ item.title }}
            </div>
            <div
              class="mt-4 text-base font-medium leading-7 tracking-[-1.1%] text-gray-600"
            >
              {{ item.description }}
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="py-14 sm:py-28 px-4 sm:px-8 lg:px-12 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-2xl mx-auto text-center">
          <h2
            class="text-4xl sm:text-5xl sm:leading-14 font-semibold tracking-[-1%] text-gray-950"
          >
            {{ publicCopy('featureByFeature') }}
            <br />
            {{ publicCopy('comparison') }}
          </h2>
          <p
            class="mt-4 text-base tracking-[-1.1%] font-medium leading-8 text-gray-600"
          >
            {{ featureSectionSubtitle ?? publicCopy('comparisonFeatureSubtitle') }}
          </p>
        </div>

        <div class="mt-12 sm:mt-16">
          <div class="grid gap-4 md:hidden">
            <div
              v-for="row in featureComparison"
              :key="row.label"
              class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm"
            >
              <div class="border-b border-gray-100 bg-gray-50 px-5 py-4 text-sm font-semibold leading-5 text-gray-950">
                {{ row.label }}
              </div>
              <div class="divide-y divide-gray-100">
                <div class="flex items-start justify-between gap-4 px-5 py-4">
                  <div class="flex min-w-0 items-center gap-2">
                    <img src="/img/logo.svg" alt="OpnForm" class="h-6 w-6 shrink-0" />
                    <span class="text-sm font-semibold leading-5 text-gray-950">
                      OpnForm
                    </span>
                  </div>
                  <div class="flex justify-end text-right text-sm font-medium leading-5 text-gray-700">
                    <UIcon
                      v-if="isYesCell(row.cells[0])"
                      name="i-heroicons-check"
                      class="h-5 w-5 text-green-500"
                    />
                    <UIcon
                      v-else-if="isNoCell(row.cells[0])"
                      name="i-heroicons-x-mark"
                      class="h-5 w-5 text-red-500"
                    />
                    <span v-else>
                      {{ row.cells[0] }}
                    </span>
                  </div>
                </div>
                <div class="flex items-start justify-between gap-4 px-5 py-4">
                  <div class="flex min-w-0 items-center gap-2">
                    <Icon
                      :name="competitorIcon"
                      :class="competitorIconClass"
                      class="h-6 w-6 shrink-0"
                    />
                    <span class="text-sm font-semibold leading-5 text-gray-950">
                      {{ competitorName }}
                    </span>
                  </div>
                  <div class="flex justify-end text-right text-sm font-medium leading-5 text-gray-700">
                    <UIcon
                      v-if="isYesCell(row.cells[1])"
                      name="i-heroicons-check"
                      class="h-5 w-5 text-green-500"
                    />
                    <UIcon
                      v-else-if="isNoCell(row.cells[1])"
                      name="i-heroicons-x-mark"
                      class="h-5 w-5 text-red-500"
                    />
                    <span v-else>
                      {{ row.cells[1] }}
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div
            class="hidden rounded-[24px] border border-gray-200 overflow-hidden bg-white md:block"
          >
            <table class="w-full border-collapse">
              <thead>
                <tr class="bg-white">
                  <th
                    class="w-[40%] sm:w-[45%] px-4 py-5 text-left text-sm font-semibold text-gray-700 border-b border-gray-200"
                  />
                  <th
                    class="w-[30%] sm:w-[27.5%] px-4 py-5 border-b border-l border-gray-200 text-center"
                  >
                    <div
                      class="flex items-center justify-center flex-col sm:flex-row gap-3"
                    >
                      <img src="/img/logo.svg" alt="OpnForm" class="h-8 w-8" />
                      <span class="text-lg font-semibold text-gray-950"
                        >OpnForm</span
                      >
                    </div>
                  </th>
                  <th
                    class="w-[30%] sm:w-[27.5%] px-2 py-5 border-b border-l border-gray-200 text-center"
                  >
                    <div class="flex items-center justify-center gap-3">
                      <Icon
                        :name="competitorIcon"
                        :class="competitorIconClass"
                        class="h-8 w-8"
                      />
                      <span class="text-lg font-semibold text-gray-950">{{
                        competitorName
                      }}</span>
                    </div>
                  </th>
                </tr>
              </thead>

              <tbody>
                <tr
                  v-for="row in featureComparison"
                  :key="row.label"
                  class="border-b border-gray-200 last:border-b-0"
                >
                  <td
                    class="px-4 sm:px-8 py-4 text-sm sm:text-base sm:leading-7 trackig-[-1.1%] font-medium text-gray-950"
                  >
                    {{ row.label }}
                  </td>

                  <td class="px-8 py-4 text-center border-l border-gray-200">
                    <div class="flex items-center justify-center gap-2">
                      <UIcon
                        v-if="isYesCell(row.cells[0])"
                        name="i-heroicons-check"
                        class="h-6 w-6 text-green-500"
                      />
                      <UIcon
                        v-else-if="isNoCell(row.cells[0])"
                        name="i-heroicons-x-mark"
                        class="h-6 w-6 text-red-500"
                      />
                      <span
                        v-else
                        class="text-sm sm:text-base sm:leading-7 trackig-[-1.1%] font-medium text-gray-600"
                      >
                        {{ row.cells[0] }}
                      </span>
                    </div>
                  </td>

                  <td class="px-8 py-4 text-center border-l border-neutral-200">
                    <div class="flex items-center justify-center gap-2">
                      <UIcon
                        v-if="isYesCell(row.cells[1])"
                        name="i-heroicons-check"
                        class="h-6 w-6 text-green-500"
                      />
                      <UIcon
                        v-else-if="isNoCell(row.cells[1])"
                        name="i-heroicons-x-mark"
                        class="h-6 w-6 text-red-500"
                      />
                      <span
                        v-else
                        class="text-sm sm:text-base sm:leading-7 trackig-[-1.1%] font-medium text-gray-600"
                      >
                        {{ row.cells[1] }}
                      </span>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </section>

    <section v-if="displayCompetitorPrice" class="py-14 sm:py-28 px-4 sm:px-8 lg:px-12 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-2xl mx-auto text-center">
          <h2
            class="text-4xl sm:text-5xl sm:leading-14 font-semibold tracking-[-1%] text-gray-950"
          >
            {{ publicCopy('seeTheRealCostAsYour') }}
            <br />
            {{ publicCopy('usageGrows') }}
          </h2>
          <p
            class="mt-4 text-base tracking-[-1.1%] font-medium leading-8 text-gray-600"
          >
            {{ publicCopy('moveTheSliderToEstimateYourMonthly') }}
          </p>
        </div>

        <div class="mt-12 sm:mt-16 max-w-3xl mx-auto">
          <div class="text-center text-xl leading-7 font-medium text-gray-950">
            {{ publicCopy('expectedSubmissionsPerMonth') }}
          </div>

          <div class="mt-6">
            <input
              v-model.number="submissionsIndex"
              type="range"
              :min="0"
              :max="submissionOptions.length - 1"
              :step="1"
              class="w-full h-2 rounded-full appearance-none cursor-pointer"
              :style="sliderStyle"
            />
          </div>

          <div
            class="mt-2 grid grid-cols-11 gap-2 text-center text-xs sm:text-sm leading-5 tracking-[-0.6%] font-medium text-gray-600"
          >
            <div
              v-for="(val, idx) in submissionOptions"
              :key="val"
              class="flex flex-col items-center"
            >
              <div class="h-3 w-px bg-gray-300" />
              <div class="mt-2 whitespace-nowrap">
                {{ formatSubmissionsLabel(val, idx) }}
              </div>
            </div>
          </div>
        </div>

        <div class="mt-10 sm:mt-12 grid gap-6 sm:grid-cols-2 max-w-xl mx-auto">
          <div
            class="rounded-3xl border border-gray-200 bg-gray-50 p-8 text-center"
          >
            <div class="text-2xl leading-8 font-medium text-gray-950">
              OpnForm
            </div>
            <div
              class="mt-4 text-4xl sm:text-[56px] sm:leading-16 font-medium tracking-[-1%] text-gray-950"
            >
              {{ formatCurrency(opnformPrice) }}
            </div>
          </div>

          <div
            class="rounded-3xl border border-gray-200 bg-gray-50 p-8 text-center"
          >
            <div class="text-2xl leading-8 font-medium text-gray-950">
              {{ competitorName }}
            </div>
            <div
              class="mt-4 text-4xl sm:text-[56px] sm:leading-16 font-medium tracking-[-1%] text-gray-950"
            >
              {{ formatCurrency(competitorPrice) }}
            </div>
          </div>
        </div>

        <div
          class="mt-6 text-center text-xl font-medium leading-7 text-gray-950"
        >
          {{ publicCopy('youSave') }} {{ formatCurrency(monthlySavings) }} {{ publicCopy('perMonthWithOpnform') }}
        </div>
      </div>
    </section>

    <section class="py-14 sm:py-28 px-4 sm:px-8 lg:px-12 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-2xl mx-auto text-center">
          <h2
            class="text-4xl sm:text-5xl sm:leading-14 font-semibold tracking-[-1%] text-gray-950"
          >
            {{ publicCopy('integrationsThat') }}
            <br />
            {{ publicCopy('workForYou') }}
          </h2>
          <p
            class="mt-4 text-base tracking-[-1.1%] font-medium leading-8 text-gray-600"
          >
            {{ publicCopy('connectOpnformToYourFavoriteToolsIn') }}
          </p>
          <p
            class="mt-4 text-base tracking-[-1.1%] font-medium leading-8 text-gray-600"
          >
            {{ publicCopy('syncFormDataAutomaticallyWithEmailGoogle') }}
            <br class="hidden sm:block" />
            {{ publicCopy('viaWebhooksAndAutomationPlatforms') }}
          </p>
        </div>

        <div class="mt-12 sm:mt-14 max-w-md mx-auto">
          <div class="flex justify-center items-center gap-3 sm:gap-6">
            <div
              v-for="item in integrationLogosrow1"
              :key="item.name"
              :title="item.name"
              class="border flex items-center justify-center rounded-2xl h-15 w-15 sm:h-30 sm:w-30"
            >
              <UIcon
                :name="item.icon"
                class="h-10 sm:h-14 w-10 sm:w-14"
                :class="item.iconClass"
              />
            </div>
          </div>
          <div class="mt-3 sm:mt-6 flex justify-center items-center gap-3 sm:gap-6">
            <div
              v-for="item in integrationLogosrow2"
              :key="item.name"
              :title="item.name"
              class="border flex items-center justify-center rounded-2xl h-15 w-15 sm:h-30 sm:w-30"
            >
              <UIcon
                :name="item.icon"
                class="h-10 sm:h-14 w-10 sm:w-14"
                :class="item.iconClass"
              />
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="py-14 sm:py-28 px-4 sm:px-8 lg:px-12 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-2xl mx-auto text-center">
          <h2
            class="text-4xl sm:text-5xl sm:leading-14 font-semibold tracking-[-1%] text-gray-950"
          >
            {{ publicCopy('privacyFirstAnd') }}
            <br />
            {{ publicCopy('openByDesign') }}
          </h2>
          <p
            class="mt-4 text-base tracking-[-1.1%] font-medium leading-8 text-gray-600"
          >
            {{ publicCopy('builtForTeamsEnterprisesAndDevelopersWho') }}
          </p>
        </div>

        <div class="mt-12 sm:mt-16 grid gap-6 md:grid-cols-2">
          <div
            v-for="item in privacyFeatures"
            :key="item.title"
            class="rounded-3xl border border-gray-200 bg-gray-50 p-8 flex gap-6 items-start"
          >
            <div
              class="h-16 w-16 rounded-[20px] bg-white shadow-sm flex items-center justify-center shrink-0"
            >
              <UIcon :name="item.icon" class="h-8 w-8 text-blue-600" />
            </div>

            <div>
              <div class="text-xl leading-7 font-medium text-gray-950">
                {{ item.title }}
              </div>
              <div
                class="mt-3 text-base font-medium leading-7 tracking-[-1.1%] text-gray-600"
              >
                {{ item.description }}
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <FaqSection
      :title="`${competitorName} Alternative FAQ`"
      :description="`Clear answers for teams comparing ${competitorName} and OpnForm.`"
      :faqs="resolvedComparisonFaqs"
      :show-contact="false"
      id-prefix="comparison-faq-answer"
    />

    <section class="py-14 sm:py-28 px-4 sm:px-8 lg:px-12 bg-white">
      <Testimonials />
    </section>

    <OpenFormFooter />
  </div>
</template>

<script setup>
import LiveDemo from "~/components/pages/welcome/LiveDemo.vue"
import Testimonials from "~/components/pages/welcome/Testimonials.vue"
import { useIsAuthenticated } from "~/composables/useIsAuthenticated.js"

const { publicCopy, publicPath, publicFormImportPath, publicLocale, publicFormatLocale } = usePublicSite()

const props = defineProps({
  competitorName: {
    type: String,
    required: true,
  },
  competitorIcon: {
    type: String,
    required: true,
  },
  competitorIconClass: {
    type: String,
    default: null,
  },
  heroTitle: {
    type: String,
    required: true,
  },
  /** Overrides default: `Have a {competitor} URL? Import it now` */
  heroSecondaryCtaLabel: {
    type: String,
    default: null,
  },
  heroSecondaryCtaTo: {
    type: [String, Object],
    default: null,
  },
  heroImportSource: {
    type: String,
    default: null,
  },
  opnformPlanLabel: {
    type: String,
    default: "Free",
  },
  competitorPlanLabel: {
    type: String,
    default: "Free",
  },
  planComparisonTitle: {
    type: String,
    default: null,
  },
  planComparisonSubtitle: {
    type: String,
    default: null,
  },
  featureSectionSubtitle: {
    type: String,
    default: null,
  },
  freePlanComparison: {
    type: Array,
    required: true,
  },
  switchReasons: {
    type: Array,
    required: true,
  },
  featureComparison: {
    type: Array,
    required: true,
  },
  comparisonFaqs: {
    type: Array,
    default: null,
  },
  getCompetitorPrice: {
    type: Function,
    default: null,
  },
})

const { isAuthenticated: authenticated } = useIsAuthenticated()
const route = useRoute()

const switchSectionTitle = computed(
  () => publicCopy('whySwitchToOpnform', { competitor: props.competitorName }),
)

const defaultComparisonFaqs = computed(() => [
  {
    question: "Is OpnForm open source?",
    answer:
      "Yes. OpnForm is an open-source form builder. You can use the managed cloud service or self-host the core product when you need more control.",
  },
  {
    question: "Can I self-host OpnForm?",
    answer:
      "Yes. OpnForm can be self-hosted. The Community self-hosted edition includes the core product, while self-hosted Enterprise unlocks advanced team, identity, and governance features.",
  },
  {
    question: `Is OpnForm a good alternative to ${props.competitorName}?`,
    answer:
      `OpnForm is a good alternative to ${props.competitorName} if you want unlimited submissions, open-source transparency, API/webhooks, and deployment control. ${props.competitorName} may still be a better fit if your team relies on its specific ecosystem or templates.`,
  },
  {
    question: `Can I migrate forms from ${props.competitorName} to OpnForm?`,
    answer:
      `You can recreate forms in OpnForm using templates, imports when available, or the form builder. Some ${props.competitorName}-specific logic or integrations may need to be configured manually.`,
  },
  {
    question: "Does OpnForm include unlimited submissions?",
    answer:
      "Yes. OpnForm includes unlimited submissions on all plans, including the Free plan.",
  },
])

const resolvedComparisonFaqs = computed(() =>
  props.comparisonFaqs && props.comparisonFaqs.length > 0
    ? props.comparisonFaqs
    : defaultComparisonFaqs.value,
)

const comparisonSchema = computed(() => buildSchemaGraph([
  buildWebPageSchema({
    name: props.heroTitle,
    description: `Compare OpnForm and ${props.competitorName} for pricing, features, integrations, privacy, and open-source deployment control.`,
    path: route.path,
  }),
  buildBreadcrumbSchema([
    { name: "Home", path: "/" },
    { name: props.heroTitle, path: route.path },
  ]),
  buildFaqSchema(resolvedComparisonFaqs.value),
]))

useJsonLd("comparison-schema", comparisonSchema)

const resolvedPlanComparisonTitle = computed(
  () =>
    props.planComparisonTitle ??
    publicCopy('compareFreePlans', { competitor: props.competitorName }),
)

const resolvedPlanComparisonTitleLines = computed(() =>
  resolvedPlanComparisonTitle.value.split("\n"),
)

const resolvedPlanComparisonSubtitle = computed(
  () =>
    props.planComparisonSubtitle ??
    publicCopy('defaultPlanComparisonSubtitle'),
)

const resolvedHeroSecondaryCtaLabel = computed(
  () =>
    props.heroSecondaryCtaLabel ??
    publicCopy('importCompetitorForm', { competitor: props.competitorName }),
)

const planTranslations = { Free: 'freePlanName', 'Self-hosted': 'selfHostedPlanName' }
const planLabel = label => planTranslations[label] ? publicCopy(planTranslations[label]) : label

const resolvedHeroSecondaryCtaTo = computed(() => {
  if (props.heroSecondaryCtaTo) {
    return props.heroSecondaryCtaTo
  }

  if (!props.heroImportSource) {
    return null
  }

  return publicFormImportPath(props.heroImportSource, authenticated.value)
})

const integrationLogosrow1 = [
  {name: "Email", icon: "heroicons:envelope-20-solid", iconClass: "text-[#2563EB]" },
  { name: "Slack", icon: "simple-icons:slack", iconClass: "text-[#4A154B]" },
  { name: "Discord", icon: "ic:baseline-discord", iconClass: "text-[#5865F2]" },
  { name: "Webhook", icon: "material-symbols:webhook", iconClass: "text-[#0061FF]" },
]

const integrationLogosrow2 = [
  { name: "Telegram", icon: "mdi:telegram", iconClass: "text-[#27A7E7]" },
  { name: "Zapier", icon: "simple-icons:zapier", iconClass: "text-[#FF4A00]" },
  { name: "Google Sheets", icon: "mdi:google-spreadsheet", iconClass: "text-[#34A853]" },
  { name: "n8n", icon: "simple-icons:n8n", iconClass: "text-[#EA4B71]" },
]

const privacyFeatures = [
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('openSource650fab'),
    description:
      publicCopy('selfHostOpnformOrUseOurManaged'),
  },
  {
    icon: "i-heroicons-globe-europe-africa",
    title: publicCopy('gdprCompliant'),
    description: publicCopy('yourFormsAndResponsesStayPrivateAnd'),
  },
  {
    icon: "i-heroicons-check-badge",
    title: publicCopy('enterpriseReady'),
    description:
      publicCopy('ssoApiAccessCustomSlasAndAdvanced'),
  },
  {
    icon: "i-heroicons-shield-check",
    title: publicCopy('transparency'),
    description:
      publicCopy('noTrackingPixelsNoHiddenAnalyticsJust'),
  },
]


const displayCompetitorPrice = computed(() => {
  return (props.getCompetitorPrice) ? true : false
})

function isYesCell(value) {
  return value === "Y" || value === true
}

function isNoCell(value) {
  return value === "N" || value === false
}

const submissionOptions = [
  100, 250, 500, 1000, 2500, 5000, 7500, 10000, 15000, 20000, 25000,
]
const submissionsIndex = ref(7)

const submissionsPerMonth = computed(
  () => submissionOptions[submissionsIndex.value] ?? 10000,
)
const sliderPercent = computed(
  () => (submissionsIndex.value / (submissionOptions.length - 1)) * 100,
)
const sliderStyle = computed(() => ({
  background: `linear-gradient(to right, #2563eb 0%, #2563eb ${sliderPercent.value}%, #f3f4f6 ${sliderPercent.value}%, #f3f4f6 100%)`,
}))

function formatSubmissionsLabel(value, idx) {
  const formatted = new Intl.NumberFormat(publicFormatLocale.value).format(value)
  return idx === submissionOptions.length - 1 ? `${formatted}+` : formatted
}

function formatCurrency(amount) {
  return new Intl.NumberFormat(publicFormatLocale.value, {
    style: "currency",
    currency: "USD",
    currencyDisplay: publicLocale.value === "en" ? "symbol" : "code",
    maximumFractionDigits: 0,
  }).format(amount)
}

const opnformPrice = computed(() => 0)
const competitorPrice = computed(() =>
  props.getCompetitorPrice(submissionsPerMonth.value),
)
const monthlySavings = computed(() =>
  Math.max(0, competitorPrice.value - opnformPrice.value),
)
</script>
