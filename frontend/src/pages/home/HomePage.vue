<template>
  <div class="flex justify-center mt-10">
    <Card class="w-full max-w-md">
      <CardHeader>
        <CardTitle class="text-3xl font-bold text-center">
          Checkers Game
        </CardTitle>
        <CardDescription class="text-center">
          Online multiplayer checkers platform
        </CardDescription>
      </CardHeader>
      <CardContent class="space-y-6">
        <p class="text-sm text-muted-foreground text-center">
          The game board and matchmaking will live here.
        </p>

        <div class="flex flex-col items-center gap-3 pb-4">
          <Button as-child>
            <RouterLink :to="{ name: 'singleplayer' }">
              Singleplayer
            </RouterLink>
          </Button>

          <Button as-child variant="secondary">
            <RouterLink :to="{ name: 'about' }">
              About the project
            </RouterLink>
          </Button>
        </div>
      </CardContent>
    </Card>
  </div>
</template>

<script setup>
import { Button } from '@/components/ui/button'
import { RouterLink } from 'vue-router'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle
} from '@/components/ui/card'
</script>
