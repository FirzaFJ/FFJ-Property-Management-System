import { defineStore } from 'pinia';
import { ref } from 'vue';
import api from '../api/axios';

export const usePropertyStore = defineStore('property', () => {
  const properties = ref([]);
  const units = ref([]);
  const loading = ref(false);

  const fetchProperties = async () => {
    loading.value = true;
    try {
      const { data } = await api.get('/properties');
      properties.value = data.data;
    } catch (error) {
      console.error('Gagal mengambil data properti', error);
    } finally {
      loading.value = false;
    }
  };

  const fetchUnits = async (propertyId) => {
    loading.value = true;
    try {
      const { data } = await api.get(`/properties/${propertyId}/units`);
      units.value = data.data;
    } catch (error) {
      console.error('Gagal mengambil data unit', error);
    } finally {
      loading.value = false;
    }
  };

  return { properties, units, loading, fetchProperties, fetchUnits };
});
