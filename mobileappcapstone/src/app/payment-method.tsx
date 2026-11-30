import React, { useState } from 'react';
import { View, Text, StyleSheet, ScrollView, TouchableOpacity, Image } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { useTheme } from '../contexts/ThemeContext';

interface PaymentMethod {
  id: string;
  name: string;
  description: string;
  icon: any;
}

const paymentMethods: PaymentMethod[] = [
  {
    id: 'bank_transfer',
    name: 'Bank Transfer',
    description: 'Transfer through BPI or GoTyme Bank, then upload your proof of payment.',
    icon: require('@/assets/images/paymentmethodimage/mastercard.png'),
  },
];

export default function PaymentMethodScreen() {
  const { colors } = useTheme();
  const {
    quotationId,
    amount,
    totalQuotation,
    remainingBalance,
    dueLabel,
    validUntil,
  } = useLocalSearchParams<{
    quotationId: string;
    amount: string;
    totalQuotation?: string;
    remainingBalance?: string;
    dueLabel?: string;
    validUntil?: string;
  }>();
  const [selectedMethod, setSelectedMethod] = useState<string | null>(null);

  const dueNowNum = amount ? parseFloat(amount) : 0;
  const totalQNum = totalQuotation ? parseFloat(totalQuotation) : dueNowNum;
  const remBalNum = remainingBalance ? parseFloat(remainingBalance) : Math.max(0, totalQNum - dueNowNum);

  const handleSelect = (id: string) => {
    setSelectedMethod(id);
  };

  const handleContinue = () => {
    if (!selectedMethod) return;

    router.push({
      pathname: '/payment',
      params: {
        quotationId,
        amount,
        totalQuotation: totalQuotation || String(totalQNum),
        remainingBalance: remainingBalance || String(remBalNum),
        dueLabel: dueLabel || 'Before production',
        validUntil: validUntil || '',
        paymentMethod: selectedMethod,
      },
    });
  };

  return (
    <View style={[styles.container, { backgroundColor: colors.background }]}>
      <ScrollView contentContainerStyle={styles.scrollContent}>
        <View style={styles.header}>
          <TouchableOpacity style={[styles.backButton, { backgroundColor: '#2196F3' }]} onPress={() => router.back()}>
            <Text style={styles.backButtonText}>Back</Text>
          </TouchableOpacity>
          <View style={styles.headerText}>
            <Text style={[styles.headerTitle, { color: colors.text }]}>Payment Method</Text>
            <Text style={[styles.headerSubtitle, { color: colors.textSecondary }]}>Choose how you want to pay</Text>
          </View>
        </View>

        <View style={[styles.amountCard, { backgroundColor: colors.card, borderColor: colors.border }]}>
          <Text style={[styles.amountLabel, { color: colors.textSecondary }]}>
            Amount Due Now ({dueLabel || 'Initial Payment'})
          </Text>
          <Text style={[styles.amountValue, { color: '#2196F3' }]}>
            ₱{dueNowNum.toLocaleString('en-PH')}
          </Text>
          {totalQNum > 0 && (
            <View style={{ marginTop: 10, paddingTop: 10, borderTopWidth: 1, borderTopColor: colors.border, gap: 4, width: '100%' }}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                <Text style={{ fontSize: 12, color: colors.textSecondary }}>Total Quotation Amount</Text>
                <Text style={{ fontSize: 12, fontWeight: '700', color: colors.text }}>₱{totalQNum.toLocaleString('en-PH')}</Text>
              </View>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                <Text style={{ fontSize: 12, color: colors.textSecondary }}>Remaining Balance (Before Pickup)</Text>
                <Text style={{ fontSize: 12, fontWeight: '700', color: remBalNum > 0 ? '#F59E0B' : '#10B981' }}>
                  ₱{remBalNum.toLocaleString('en-PH')}
                </Text>
              </View>
              {validUntil ? (
                <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                  <Text style={{ fontSize: 12, color: colors.textSecondary }}>Payment Deadline</Text>
                  <Text style={{ fontSize: 12, fontWeight: '700', color: colors.text }}>
                    {new Date(validUntil).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' })}
                  </Text>
                </View>
              ) : null}
            </View>
          )}
        </View>

        <View style={styles.paymentOptions}>
          {paymentMethods.map((method) => (
            <TouchableOpacity
              key={method.id}
              style={[
                styles.paymentCard,
                selectedMethod === method.id && styles.selectedCard,
                { backgroundColor: colors.card, borderColor: colors.border },
                selectedMethod === method.id && { borderColor: '#2196F3' },
              ]}
              onPress={() => handleSelect(method.id)}
              activeOpacity={0.7}
            >
              <View style={styles.cardContent}>
                <Image source={method.icon} style={styles.paymentIcon} />
                <View style={styles.paymentInfo}>
                  <Text style={[styles.paymentName, { color: colors.text }]}>{method.name}</Text>
                  <Text style={[styles.paymentDescription, { color: colors.textSecondary }]}>{method.description}</Text>
                </View>
                <View style={[styles.radioButton, { borderColor: colors.border }, selectedMethod === method.id && { borderColor: '#2196F3' }]}>
                  {selectedMethod === method.id && <View style={[styles.radioInner, { backgroundColor: '#2196F3' }]} />}
                </View>
              </View>
            </TouchableOpacity>
          ))}
        </View>

        {selectedMethod && (
          <TouchableOpacity style={[styles.continueButton, { backgroundColor: '#2196F3' }]} onPress={handleContinue}>
            <Text style={styles.continueButtonText}>Continue</Text>
          </TouchableOpacity>
        )}
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
  },
  scrollContent: {
    padding: 20,
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 24,
  },
  backButton: {
    backgroundColor: '#2196F3',
    borderRadius: 12,
    paddingHorizontal: 16,
    paddingVertical: 10,
    marginRight: 16,
  },
  backButtonText: {
    color: '#ffffff',
    fontSize: 15,
    fontWeight: '700',
  },
  headerText: {
    flex: 1,
  },
  headerTitle: {
    fontSize: 24,
    fontWeight: '800',
    marginBottom: 4,
  },
  headerSubtitle: {
    fontSize: 14,
  },
  amountCard: {
    borderRadius: 16,
    padding: 20,
    marginBottom: 24,
    borderWidth: 1,
    alignItems: 'center',
  },
  amountLabel: {
    fontSize: 13,
    marginBottom: 6,
  },
  amountValue: {
    fontSize: 28,
    fontWeight: '800',
  },
  paymentOptions: {
    marginBottom: 24,
  },
  paymentCard: {
    borderRadius: 16,
    padding: 20,
    marginBottom: 16,
    borderWidth: 2,
  },
  selectedCard: {
  },
  cardContent: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  paymentIcon: {
    width: 50,
    height: 50,
    resizeMode: 'contain',
    marginRight: 16,
  },
  paymentInfo: {
    flex: 1,
  },
  paymentName: {
    fontSize: 16,
    fontWeight: '700',
    marginBottom: 4,
  },
  paymentDescription: {
    fontSize: 13,
    lineHeight: 18,
  },
  radioButton: {
    width: 24,
    height: 24,
    borderRadius: 12,
    borderWidth: 2,
    justifyContent: 'center',
    alignItems: 'center',
  },
  selectedRadio: {
  },
  radioInner: {
    width: 12,
    height: 12,
    borderRadius: 6,
  },
  continueButton: {
    backgroundColor: '#2196F3',
    borderRadius: 14,
    padding: 18,
    alignItems: 'center',
    marginTop: 16,
  },
  continueButtonText: {
    color: '#ffffff',
    fontSize: 16,
    fontWeight: '700',
  },
});
