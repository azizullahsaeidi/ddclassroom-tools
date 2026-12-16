<template>
    <Head title="Student Class Promotion" />
    <AuthenticatedLayout>
        <div class="rounded-lg border bg-white p-6">
            <h2 class="text-base font-semibold text-gray-900">Student Class Promotion</h2>
            <p class="mt-2 text-sm text-gray-600">
                Select the previous class and enrollment year to view students enrolled in that class for that year.
                Final exam results are checked for the same year. Only eligible students with passing results will be promoted.
            </p>

            <a href="/student-class-transfer" class="mt-3 inline-block text-sm text-indigo-600">Transfer an individual student to another class</a>
            <form @submit.prevent="submit">
                <div class="mt-6 grid gap-5 sm:grid-cols-4">
                    <div>
                        <label for="previous-class" class="block text-sm font-medium">Previous Class</label>
                        <select id="previous-class" v-model="form.from_sub_grade_id" @change="loadStudents" :disabled="saving" class="mt-2 w-full rounded-md border-gray-300">
                            <option value="">Select a class</option>
                            <option v-for="grade in grades" :key="grade.id" :value="grade.id">{{ grade.full_name }}</option>
                        </select>
                        <p class="mt-2 text-sm text-red-600">{{ errors.from_sub_grade_id }}</p>
                    </div>
                    <div>
                        <label for="exam-year" class="block text-sm font-medium">Previous Enrollment Year</label>
                        <select id="exam-year" v-model="form.exam_year" @change="loadStudents" :disabled="saving" class="mt-2 w-full rounded-md border-gray-300">
                            <option value="">Select enrollment year</option>
                            <option v-for="year in years" :key="year.id" :value="year.name">{{ year.name }}</option>
                        </select>
                        <p class="mt-2 text-sm text-red-600">{{ errors.exam_year }}</p>
                    </div>
                    <div>
                        <label for="new-year" class="block text-sm font-medium">New Enrollment Year</label>
                        <select id="new-year" v-model="form.year" @change="loadStudents" :disabled="saving" class="mt-2 w-full rounded-md border-gray-300">
                            <option value="">Select new year</option>
                            <option v-for="year in years" :key="year.id" :value="year.name" :disabled="form.exam_year && Number(year.name) <= Number(form.exam_year)">{{ year.name }}</option>
                        </select>
                        <p class="mt-2 text-sm text-red-600">{{ errors.year }}</p>
                    </div>
                    <div>
                        <label for="new-class" class="block text-sm font-medium">New Class</label>
                        <select id="new-class" v-model="form.to_sub_grade_id" :disabled="loading || saving || !form.year || !form.from_sub_grade_id" class="mt-2 w-full rounded-md border-gray-300">
                            <option value="">Select destination</option>
                            <option v-for="grade in destinationClasses" :key="grade.id" :value="grade.id" :disabled="grade.occupied">
                                {{ grade.full_name }}{{ grade.occupied ? ' — Enrolled in ' + form.year : '' }}
                            </option>
                        </select>
                        <p class="mt-2 text-sm text-red-600">{{ errors.to_sub_grade_id }}</p>
                    </div>
                </div>
                <p class="mt-4 text-sm text-gray-600">The new class must belong to the same country, have a higher grade, and have no students enrolled for the selected new enrollment year.</p>
                <p v-if="loading" class="mt-4" role="status">Loading students…</p>
                <div v-else-if="form.from_sub_grade_id && form.exam_year" class="mt-6">
                    <p class="mb-3 font-medium">{{ students.length }} students · {{ eligibleCount }} eligible for promotion</p>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-100"><tr><th class="p-3">No.</th><th class="p-3">ID</th><th class="p-3">Student</th><th class="p-3">Class Membership</th><th class="p-3">Exam Result</th><th class="p-3">Promotion Status</th></tr></thead>
                            <tbody>
                                <tr v-for="(student, index) in students" :key="student.id" class="border-b">
                                    <td class="p-3">{{ index + 1 }}</td>
                                    <td class="p-3">{{ student.id_number }}</td><td class="p-3">{{ student.name }}</td>
                                    <td class="p-3">{{ student.membership }}</td><td class="p-3">{{ student.result }}</td>
                                    <td class="p-3" :class="student.eligible ? 'text-green-700' : 'text-red-600'">{{ student.reason }}</td>
                                </tr>
                                <tr v-if="!students.length"><td colspan="6" class="p-4 text-center">No enrollments found for this class and year.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="mt-6 text-right">
                    <button type="submit" :disabled="saving || loading || !eligibleCount || !form.to_sub_grade_id || !form.year || Number(form.year) <= Number(form.exam_year)" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">
                        {{ saving ? 'Promoting…' : 'Promote eligible students' }}
                    </button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
    import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
    import { Head, router } from '@inertiajs/vue3';
    import { computed, reactive, ref } from 'vue';
    import Swal from 'sweetalert2';

    const props = defineProps(['grades', 'years', 'students', 'filters', 'errors']);
    const loading = ref(false);
    const saving = ref(false);
    const form = reactive({
        from_sub_grade_id: props.filters.from_sub_grade_id || '',
        exam_year: props.filters.exam_year || '',
        year: props.filters.year || '',
        to_sub_grade_id: '',
    });
    const eligibleCount = computed(() => props.students.filter(student => student.eligible).length);
    const destinationClasses = computed(() => {
        const source = props.grades.find(grade => grade.id == form.from_sub_grade_id);
        if (!source || !source.country_id) return [];

        return props.grades.filter(grade =>
            grade.country_id == source.country_id && grade.grade?.number > source.grade?.number
        );
    });

    function loadStudents() {
        form.to_sub_grade_id = '';
        router.get(route('student-class-promotion'), {
            from_sub_grade_id: form.from_sub_grade_id,
            exam_year: form.exam_year,
            year: form.year,
        }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => { loading.value = true; },
            onFinish: () => { loading.value = false; },
        });
    }

    function submit() {
        if (saving.value || loading.value) return;
        router.post(route('student-class-promotion'), form, {
            preserveScroll: true,
            onStart: () => { saving.value = true; },
            onSuccess: (page) => {
                form.to_sub_grade_id = '';
                Swal.fire('Success', page.props.flash?.success || 'Eligible students promoted successfully.', 'success');
            },
            onFinish: () => { saving.value = false; },
        });
    }
</script>
