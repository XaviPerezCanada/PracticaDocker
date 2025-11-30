const { defineConfig } = require('@vue/cli-service')
module.exports = defineConfig({
  transpileDependencies: true,
  devServer: {
    proxy: {
      '/api': {
        target: process.env.VUE_APP_API_PROXY || 'http://localhost:8000',
        changeOrigin: true,
        secure: false
      }
    }
  }
})
