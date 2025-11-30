<!-- src/components/ItemsList.vue -->
<template>
  <div>
    <h1>Items List</h1>
    
    <!-- Mostrar error si existe -->
    <div v-if="error" style="color: red; padding: 10px; margin: 10px 0; border: 1px solid red; background-color: #ffe6e6;">
      {{ error }}
    </div>
    
    <!-- Mostrar loading -->
    <div v-if="loading" style="padding: 10px;">
      Cargando...
    </div>
    
    <!-- Lista de items -->
    <ul>
      <li v-for="item in items" :key="item.id">
        {{ item.name }} - {{ item.description }}
      </li>
      <li v-if="!loading && items.length === 0">
        No hay items. Agrega uno nuevo.
      </li>
    </ul>
    
    <!-- Formulario -->
    <form @submit.prevent="addItem">
      <input 
        v-model="newItem.name" 
        placeholder="Name" 
        :disabled="loading"
        required 
      />
      <input 
        v-model="newItem.description" 
        placeholder="Description" 
        :disabled="loading"
        required 
      />
      <button type="submit" :disabled="loading">
        {{ loading ? 'Agregando...' : 'Add Item' }}
      </button>
    </form>
  </div>
</template>

<script>
import { API_URL } from '../config';

export default {
  name: 'ItemsList',
  data() {
    return {
      items: [],
      newItem: {
        name: '',
        description: ''
      },
      error: null,
      loading: false
    };
  },
  methods: {
    async fetchItems() {
      this.loading = true;
      this.error = null;
      try {
        const response = await fetch(`${API_URL}/items`);
        if (!response.ok) {
          throw new Error(`Error HTTP: ${response.status}`);
        }
        const data = await response.json();
        this.items = data;
      } catch (error) {
        console.error('Error al obtener items:', error);
        this.error = `Error al cargar items: ${error.message}`;
      } finally {
        this.loading = false;
      }
    },
    async addItem() {
      if (!this.newItem.name || !this.newItem.description) {
        this.error = 'Por favor completa todos los campos';
        return;
      }

      this.loading = true;
      this.error = null;
      try {
        const response = await fetch(`${API_URL}/items`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json'
          },
          body: JSON.stringify(this.newItem)
        });

        if (!response.ok) {
          const errorData = await response.json().catch(() => ({}));
          throw new Error(errorData.error || `Error HTTP: ${response.status}`);
        }

        const result = await response.json();
        console.log('Item agregado:', result);
        
        // Reset form and refresh list
        this.newItem = { name: '', description: '' };
        await this.fetchItems();
      } catch (error) {
        console.error('Error al agregar item:', error);
        this.error = `Error al agregar item: ${error.message}`;
      } finally {
        this.loading = false;
      }
    }
  },
  mounted() {
    this.fetchItems();
  }
};
</script>

<style scoped>
/* Puedes agregar estilos aquí */
</style>
