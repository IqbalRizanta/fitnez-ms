<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount, computed, nextTick } from 'vue'
import WorkspaceLayout from '@/shared/components/layout/WorkspaceLayout.vue'
import { adminSidebarItems } from '@/shared/components/layout/sidebarItems'
import { useLandingVisitStore } from '@/features/Landing/stores/landingVisitStore'
import { landingVisitApi } from '@/features/Landing/api/landingVisitApi'
import SkeletonStatGrid from '@/shared/components/ui/skeleton/SkeletonStatGrid.vue'
import SkeletonChartBlock from '@/shared/components/ui/skeleton/SkeletonChartBlock.vue'
import { useDeferredLoading } from '@/shared/composables/useDeferredLoading'
import type { LandingVisit } from '@/features/Landing/types/landingVisit'
import { Chart, registerables } from 'chart.js'
import StatCard from '@/shared/components/ui/StatCard.vue'
import FitnezCard from '@/shared/components/ui/FitnezCard.vue'

Chart.register(...registerables)

const store = useLandingVisitStore()
const { loading, run, shimmerStyle } = useDeferredLoading()

const trendCanvas = ref<HTMLCanvasElement | null>(null)
const countryCanvas = ref<HTMLCanvasElement | null>(null)
const cityCanvas = ref<HTMLCanvasElement | null>(null)

let trendChartInstance: Chart | null = null
let countryChartInstance: Chart | null = null
let cityChartInstance: Chart | null = null

const visitsData = ref<LandingVisit[]>([])
const ANALYTICS_VISIT_SAMPLE_SIZE = 100

onMounted(async () => {
  await run(async () => {
    await store.loadSummary()
    // Backend caps per_page at 100, so keep chart sampling within that limit.
    const res = await landingVisitApi.list({ per_page: ANALYTICS_VISIT_SAMPLE_SIZE })
    visitsData.value = res.data.data || []
  })

  // Render charts after loading is finished and canvas elements are in the DOM
  await nextTick()
  renderCharts(visitsData.value)
})

onBeforeUnmount(() => {
  if (trendChartInstance) trendChartInstance.destroy()
  if (countryChartInstance) countryChartInstance.destroy()
  if (cityChartInstance) cityChartInstance.destroy()
})

const staticIpMap: Record<string, { country: string; city: string }> = {
  '182.253.0.1': { country: 'Indonesia', city: 'Jakarta' },
  '202.130.96.1': { country: 'Indonesia', city: 'Jakarta' },
  '111.95.0.1': { country: 'Indonesia', city: 'Jakarta' },
  '8.8.8.8': { country: 'United States', city: 'Mountain View' },
  '45.32.0.1': { country: 'Singapore', city: 'Singapore City' },
  '118.189.0.1': { country: 'Singapore', city: 'Singapore City' },
  '210.140.0.1': { country: 'Japan', city: 'Tokyo' },
  '195.154.0.1': { country: 'France', city: 'Paris' },
  '82.165.0.1': { country: 'Germany', city: 'Berlin' },
  '1.1.1.1': { country: 'Australia', city: 'Sydney' },
}

function getVisitLocation(visit: LandingVisit): { country: string; city: string } {
  const ip = visit.ip_address?.trim()
  if (ip) {
    const cleanIp = ip.startsWith('::ffff:') ? ip.substring(7) : ip
    if (
      cleanIp === '127.0.0.1' ||
      cleanIp === '::1' ||
      cleanIp === 'localhost' ||
      cleanIp.startsWith('172.') ||
      cleanIp.startsWith('192.168.') ||
      cleanIp.startsWith('10.')
    ) {
      return { country: 'Local Network', city: 'Localhost' }
    }
    if (staticIpMap[cleanIp]) {
      return staticIpMap[cleanIp]
    }
  }

  const tz = visit.timezone || ''
  if (tz.includes('/')) {
    const [region, rawCity] = tz.split('/')
    return {
      country: region || 'Unknown',
      city: (rawCity || 'Unknown').replace(/_/g, ' '),
    }
  }

  return { country: 'Unknown', city: 'Unknown' }
}

const topCountry = computed(() => {
  if (!visitsData.value.length) return 'Unknown'
  const counts: Record<string, number> = {}
  visitsData.value.forEach((v) => {
    const loc = getVisitLocation(v)
    counts[loc.country] = (counts[loc.country] || 0) + 1
  })

  return Object.entries(counts).sort((a, b) => b[1] - a[1])[0]?.[0] || 'Unknown'
})

function renderCharts(visits: LandingVisit[]) {
  if (trendChartInstance) trendChartInstance.destroy()
  if (countryChartInstance) countryChartInstance.destroy()
  if (cityChartInstance) cityChartInstance.destroy()

  // 1. Line Chart: Trends Over Time
  const visitsByDate: Record<string, number> = {}
  visits.forEach((v) => {
    const dStr = v.visited_at
      ? v.visited_at.substring(0, 10)
      : new Date().toISOString().substring(0, 10)
    visitsByDate[dStr] = (visitsByDate[dStr] || 0) + (v.page_view_count || 1)
  })

  const sortedDates = Object.keys(visitsByDate).sort()
  const trendLabels = sortedDates.map((d) => {
    const dateObj = new Date(d)
    return dateObj.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
  })
  const trendCounts = sortedDates.map((d) => visitsByDate[d])

  if (trendCanvas.value) {
    trendChartInstance = new Chart(trendCanvas.value, {
      type: 'line',
      data: {
        labels: trendLabels.length ? trendLabels : ['Today'],
        datasets: [
          {
            label: 'Page Views',
            data: trendCounts.length ? trendCounts : [0],
            borderColor: '#2563eb',
            backgroundColor: 'rgba(37, 99, 235, 0.08)',
            fill: true,
            tension: 0.3,
            borderWidth: 3,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
        },
        scales: {
          y: {
            beginAtZero: true,
            ticks: { stepSize: 1 },
          },
        },
      },
    })
  }

  // 2. Doughnut Chart: Countries
  const countriesCount: Record<string, number> = {}
  visits.forEach((v) => {
    const loc = getVisitLocation(v)
    countriesCount[loc.country] = (countriesCount[loc.country] || 0) + (v.page_view_count || 1)
  })

  const countryLabels = Object.keys(countriesCount)
  const countryCounts = Object.values(countriesCount)
  const palette = ['#1e1b4b', '#2563eb', '#10b981', '#f97316', '#a855f7', '#ec4899', '#3b82f6']

  if (countryCanvas.value) {
    countryChartInstance = new Chart(countryCanvas.value, {
      type: 'doughnut',
      data: {
        labels: countryLabels.length ? countryLabels : ['No Data'],
        datasets: [
          {
            data: countryCounts.length ? countryCounts : [0],
            backgroundColor: countryLabels.map((_, index) => palette[index % palette.length]),
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'right',
            onClick: () => {}, // Disable legend click filtering
            labels: {
              boxWidth: 12,
              font: { weight: 'bold' },
            },
          },
        },
      },
    })
  }

  // 3. Horizontal Bar Chart: Cities
  const citiesCount: Record<string, number> = {}
  visits.forEach((v) => {
    const loc = getVisitLocation(v)
    citiesCount[loc.city] = (citiesCount[loc.city] || 0) + (v.page_view_count || 1)
  })

  const sortedCities = Object.entries(citiesCount)
    .sort((a, b) => b[1] - a[1])
    .slice(0, 7)

  const cityLabels = sortedCities.map((c) => c[0])
  const cityCounts = sortedCities.map((c) => c[1])

  if (cityCanvas.value) {
    cityChartInstance = new Chart(cityCanvas.value, {
      type: 'bar',
      data: {
        labels: cityLabels.length ? cityLabels : ['No Data'],
        datasets: [
          {
            label: 'Visits',
            data: cityCounts.length ? cityCounts : [0],
            backgroundColor: '#3b82f6',
            borderRadius: 8,
          },
        ],
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
        },
        scales: {
          x: {
            beginAtZero: true,
            ticks: { stepSize: 1 },
          },
        },
      },
    })
  }
}
</script>

<template>
  <WorkspaceLayout
    role="admin"
    sidebar-title="Admin"
    title="Visitor Analytics"
    subtitle="Advanced metrics and interactive geolocation trends."
    :sidebar-items="adminSidebarItems"
  >
    <div class="visitor-analytics-page" :style="shimmerStyle">
      <div v-if="loading">
        <SkeletonStatGrid :count="4" />
        <div class="skeleton-charts-grid">
          <SkeletonChartBlock />
          <SkeletonChartBlock />
        </div>
      </div>

      <template v-else>
        <!-- Stats Row -->
        <div class="analytics-grid">
          <StatCard
            label="Total Page Views"
            :value="store.summary?.total_page_views || 0"
            hint="Aggregated views"
          />
          <StatCard
            label="Unique Today"
            :value="store.summary?.unique_visitors_today || 0"
            hint="Daily unique visitors"
          />
          <StatCard
            label="Active Now"
            :value="store.summary?.active_visitors_now || 0"
            hint="Within last 60 seconds"
          />
          <StatCard label="Top Location" :value="topCountry" hint="By visitor IP / timezone" />
        </div>

        <!-- Charts Layout Grid -->
        <div class="charts-layout">
          <!-- Trend Graph (Span 8) -->
          <FitnezCard class="span-8">
            <h3 class="chart-title" style="margin-top: 0; margin-bottom: 1.25rem">
              Visitor Trends Over Time
            </h3>
            <div class="chart-container">
              <canvas ref="trendCanvas"></canvas>
            </div>
          </FitnezCard>

          <!-- Countries Doughnut (Span 4) -->
          <FitnezCard class="span-4">
            <h3 class="chart-title" style="margin-top: 0; margin-bottom: 1.25rem">
              Visits by Country
            </h3>
            <div class="chart-container">
              <canvas ref="countryCanvas"></canvas>
            </div>
          </FitnezCard>

          <!-- Cities Bar Chart (Span 12) -->
          <FitnezCard class="span-12">
            <h3 class="chart-title" style="margin-top: 0; margin-bottom: 1.25rem">
              Top 7 Cities of Origin
            </h3>
            <div class="chart-container">
              <canvas ref="cityCanvas"></canvas>
            </div>
          </FitnezCard>
        </div>
      </template>
    </div>
  </WorkspaceLayout>
</template>

<style scoped>
.visitor-analytics-page {
  width: 100%;
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
}

.analytics-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 1rem;
  width: 100%;
}

.charts-layout {
  display: grid;
  grid-template-columns: repeat(12, 1fr);
  gap: 1.5rem;
  width: 100%;
}

.chart-title {
  color: var(--color-black);
  font-size: 1.125rem;
  font-weight: 900;
}

.chart-container {
  position: relative;
  height: 320px;
  width: 100%;
}

.span-4 {
  grid-column: span 4;
}

.span-8 {
  grid-column: span 8;
}

.span-12 {
  grid-column: span 12;
}

/* Skeleton loader matching layout styles */
.skeleton-charts-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1.5rem;
  margin-top: 1.5rem;
}

/* Responsiveness */
@media (max-width: 1024px) {
  .analytics-grid {
    grid-template-columns: repeat(2, 1fr);
  }

  .span-4,
  .span-8 {
    grid-column: span 12;
  }
}

@media (max-width: 640px) {
  .analytics-grid {
    grid-template-columns: 1fr;
  }
  .skeleton-charts-grid {
    grid-template-columns: 1fr;
  }
}
</style>
